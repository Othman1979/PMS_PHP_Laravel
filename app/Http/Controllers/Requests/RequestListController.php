<?php

namespace App\Http\Controllers\Requests;

use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\Requests\RequestRules;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RequestListController extends Controller
{
    private const FILTER_KEYS = ['status', 'branch_id', 'department_id', 'user', 'overdue', 'food_safety', 'archived', 'q'];

    public function index(Request $request): View|RedirectResponse
    {
        $filters = $this->rememberFilters($request);
        if ($filters instanceof RedirectResponse) {
            return $filters;
        }

        $user = $request->user();
        $status = RequestStatus::tryFrom($filters['status'] ?? '');
        $departmentId = (int) ($filters['department_id'] ?? 0) ?: null;
        $multiBranch = Branch::isMulti();
        $branchId = $multiBranch ? ((int) ($filters['branch_id'] ?? 0) ?: null) : null;
        $createdBy = trim($filters['user'] ?? '');
        $overdue = (bool) ($filters['overdue'] ?? false);
        $foodSafety = (bool) ($filters['food_safety'] ?? false);
        $search = trim($filters['q'] ?? '');
        $seesArchive = $user->can(Permission::RequestsArchiveView->value);
        $archived = $seesArchive && ($filters['archived'] ?? false);

        $base = MaintenanceRequest::query()->visibleTo($user)->archived($archived)->inBranch($branchId)
            ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
            ->when($createdBy !== '', fn ($query) => $query->whereHas('createdBy', fn ($creator) => $creator
                ->where('full_name', 'like', "%{$createdBy}%")->orWhere('username', 'like', "%{$createdBy}%")))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('request_number', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhereHas('equipment', fn ($equipment) => $equipment->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))));

        $counts = $base->clone()->toBase()->groupBy('status')
            ->selectRaw('status, count(*) as total, sum(case when due_at < ? then 1 else 0 end) as overdue, sum(food_safety_impact) as food_safety', [now()])
            ->get()->keyBy('status');
        $open = $counts->except(RequestStatus::closedValues());

        $requests = $base->with(['equipment', 'department', 'createdBy', 'assignedTechnician', 'priority'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($overdue, fn ($query) => $query->overdue())
            ->when($foodSafety, fn ($query) => $query->where('food_safety_impact', true)->whereNotIn('status', RequestStatus::closedValues()))
            ->latest()->latest('id')
            ->paginate(25, total: $overdue || $foodSafety ? null : (int) ($status ? $counts->get($status->value)?->total : $counts->sum('total')))
            ->appends($filters);

        return view('requests.index', [
            'requests' => $requests,
            'title' => $user->role === Role::DepartmentManager ? __('DepartmentRequests') : __('AllRequests'),
            'status' => $status,
            'departmentId' => $departmentId,
            'branchId' => $branchId,
            'branches' => $multiBranch ? Branch::choices() : collect(),
            'createdBy' => $createdBy,
            'overdue' => $overdue,
            'foodSafety' => $foodSafety,
            'foodSafetyCount' => (int) $open->sum('food_safety'),
            'archived' => $archived,
            'archivedCount' => $seesArchive ? MaintenanceRequest::query()->visibleTo($user)->archived()->count() : 0,
            'search' => $search,
            'filters' => $filters,
            'counts' => $counts->map(fn (object $row) => (int) $row->total),
            'overdueCount' => (int) $open->sum('overdue'),
            'technicians' => $user->canManage() ? User::query()->assignable()->orderBy('full_name')->get(['id', 'full_name']) : collect(),
            'departments' => Department::choices()->when($branchId, fn (Collection $departments, int $id) => $departments->where('branch_id', $id)),
        ]);
    }

    /**
     * The last used filters stay in the session, so coming back to the list restores them until `?reset`.
     *
     * @return array<string, string>|RedirectResponse
     */
    private function rememberFilters(Request $request): array|RedirectResponse
    {
        $key = 'requests.filters';
        if ($request->has('reset')) {
            $request->session()->forget($key);

            return redirect()->route('requests.index');
        }

        $given = array_filter($request->only(self::FILTER_KEYS), fn (mixed $value) => is_string($value) && $value !== '');
        $saved = $request->session()->get($key, []);
        if ($saved !== [] && ! $request->hasAny([...self::FILTER_KEYS, 'page']) && ! $request->boolean('all')) {
            $request->session()->reflash();

            return redirect()->route('requests.index', $saved);
        }
        $request->session()->put($key, $given);

        return $given;
    }

    public function mine(Request $request): View
    {
        $tasks = MaintenanceRequest::query()->openTasksOf($request->user())->get();
        $recentDone = MaintenanceRequest::query()->lastDoneBy($request->user())->get();
        $tasks->concat($recentDone)->load(['equipment', 'department', 'priority']);

        return view('requests.mine', ['tasks' => $tasks, 'recentDone' => $recentDone]);
    }

    public function bulk(Request $request, RequestWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'cancel', 'close'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'technician_id' => ['required_if:action,assign', 'nullable', RequestRules::assignableTechnician()],
            'note' => ['required_if:action,cancel', 'nullable', 'string', 'max:1000'],
        ], ['note.required_if' => __('CancelReasonRequired')]);

        $user = $request->user();
        abort_unless($user->can('requests.'.$data['action']), 403);

        $technician = User::find($data['technician_id'] ?? null);
        $note = $data['note'] ?? null;
        $apply = match ($data['action']) {
            'assign' => fn (MaintenanceRequest $row) => $workflow->assign($row, $technician, $user, $note),
            'cancel' => fn (MaintenanceRequest $row) => $row->canCancel($user) ? $workflow->cancel($row, $user, $note) : false,
            'close' => fn (MaintenanceRequest $row) => $workflow->close($row, $user, $note),
        };

        $done = 0;
        foreach (MaintenanceRequest::query()->visibleTo($user)->whereKey($data['ids'])->get() as $row) {
            try {
                $done += $apply($row) === false ? 0 : 1;
            } catch (ValidationException) {
                continue;
            }
        }

        return redirect()->route('requests.index')->with('ok', __('BulkDone', ['count' => $done, 'skipped' => count($data['ids']) - $done]));
    }
}
