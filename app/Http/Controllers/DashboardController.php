<?php

namespace App\Http\Controllers;

use App\Enums\CalibrationStatus;
use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Events\RequestChanged;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenancePlan;
use App\Models\Priority;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const OPEN = [RequestStatus::New, RequestStatus::UnderReview, RequestStatus::Assigned, RequestStatus::Accepted, RequestStatus::Reopened];

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->isTechnician()) {
            $request->session()->reflash();

            return redirect()->route('requests.mine');
        }
        if ($request->user()->isEmployee()) {
            $request->session()->reflash();

            return redirect()->route('quick.find');
        }

        $user = $request->user();
        $multiBranch = Branch::isMulti();
        $branchId = $multiBranch ? ($request->integer('branch_id') ?: null) : null;
        $with = ['equipment', 'department', 'assignedTechnician', 'priority', 'teamMembers.user', 'createdBy'];
        $widgets = Setting::dashboardWidgets();
        $hasCharts = array_filter($widgets, fn (string $w) => str_starts_with($w, 'chart_')) !== [];

        return view('dashboard.index', [
            'widgets' => $widgets,
            'branches' => $multiBranch ? Branch::active()->ordered()->get() : collect(),
            'branchId' => $branchId,
            'branchDepartmentIds' => $branchId ? Department::query()->withoutEagerLoads()->where('branch_id', $branchId)->pluck('id') : null,
            'technicianLoad' => in_array('technicians', $widgets, true) ? $this->technicianLoad($user, $branchId) : collect(),
            'stats' => $this->counters($user, $branchId),
            'openCards' => in_array('today_cards', $widgets, true) ? $this->openCards($user, $with, $branchId) : collect(),
            'recent' => MaintenanceRequest::with($with)->visibleTo($user)->inBranch($branchId)->latest()->latest('id')->take(8)->get(),
            'critical' => MaintenanceRequest::with($with)->visibleTo($user)->inBranch($branchId)
                ->whereHas('priority', fn ($q) => $q->where('is_critical', true))
                ->whereNotIn('status', [RequestStatus::Closed, RequestStatus::Cancelled])
                ->latest()->take(5)->get(),
            'warrantyExpiring' => Equipment::query()->inBranch($branchId)->where('has_warranty', true)
                ->whereBetween('warranty_end', [today(), today()->addDays(60)])
                ->orderBy('warranty_end')->get(),
            'foodSafety' => $user->canManage() || $user->canApproveFoodSafety() ? $this->foodSafety($branchId) : null,
            'pmDueSoon' => PreventiveMaintenancePlan::with('equipment')->where('is_active', true)
                ->when($branchId, fn ($q) => $q->whereHas('equipment', fn ($e) => $e->inBranch($branchId)))
                ->where('next_due_date', '<=', today()->addDays(14))
                ->orderBy('next_due_date')->take(10)->get(),
            'now' => now()->toIso8601String(),
            'charts' => $hasCharts ? $this->charts($user, $branchId) : null,
        ]);
    }

    /**
     * Requests from any date that are not yet completed, closed or cancelled, most urgent first.
     *
     * @param  list<string>  $with
     * @return Collection<int, MaintenanceRequest>
     */
    private function openCards(User $user, array $with, ?int $branchId): Collection
    {
        return MaintenanceRequest::with($with)->visibleTo($user)->inBranch($branchId)
            ->whereNotIn('status', [RequestStatus::Completed, RequestStatus::Closed, RequestStatus::Cancelled])
            ->orderByRaw(Priority::rankSql().' desc')->latest()->latest('id')
            ->take(60)->get();
    }

    /** Open requests per lead technician, split by stage. */
    private function technicianLoad(User $user, ?int $branchId): Collection
    {
        $rows = MaintenanceRequest::query()->visibleTo($user)->inBranch($branchId)
            ->whereNotNull('assigned_technician_id')
            ->whereNotIn('status', RequestStatus::closedValues())
            ->selectRaw('assigned_technician_id, status, count(*) as c')
            ->groupBy('assigned_technician_id', 'status')->toBase()->get();
        $names = User::query()->whereIn('id', $rows->pluck('assigned_technician_id')->unique())->pluck('full_name', 'id');

        return $rows->groupBy('assigned_technician_id')->map(function ($group, $id) use ($names) {
            $by = $group->pluck('c', 'status')->map(fn ($c) => (int) $c);

            return [
                'name' => $names[$id] ?? '-',
                'waiting' => $by->only([RequestStatus::Assigned->value, RequestStatus::Accepted->value, RequestStatus::Reopened->value])->sum(),
                'inProgress' => (int) ($by[RequestStatus::InProgress->value] ?? 0),
                'postponed' => (int) ($by[RequestStatus::WaitingParts->value] ?? 0),
                'total' => $by->sum(),
            ];
        })->sortByDesc('total')->values();
    }

    /** Polled by pages when WebSockets are unavailable: ids of visible requests changed since `since`. */
    public function changes(Request $request): JsonResponse
    {
        $since = $request->date('since')?->setTimezone(config('app.timezone')) ?? now()->subMinute();

        return response()->json([
            'ids' => MaintenanceRequest::query()->visibleTo($request->user())->where('updated_at', '>', $since)->limit(50)->pluck('id'),
            'now' => now()->toIso8601String(),
        ]);
    }

    /** @return array<string, mixed> HACCP attention items: open food-safety faults, calibration due/expired, equipment awaiting commissioning, overdue permanent repairs */
    private function foodSafety(?int $branchId): array
    {
        $measuring = Equipment::query()->inBranch($branchId)->measuringDevices()->get();

        return [
            'openFaults' => MaintenanceRequest::query()->inBranch($branchId)->where('food_safety_impact', true)->whereNotIn('status', RequestStatus::closedValues())->count(),
            'awaitingRelease' => MaintenanceRequest::query()->inBranch($branchId)->where('status', RequestStatus::Completed)->whereNull('released_at')
                ->whereHas('equipment', fn ($q) => $q->where('food_contact', true))->count(),
            'calibrationExpired' => $measuring->filter(fn (Equipment $e) => $e->calibrationStatus() === CalibrationStatus::Expired)->count(),
            'calibrationDueSoon' => $measuring->filter(fn (Equipment $e) => in_array($e->calibrationStatus(), [CalibrationStatus::DueSoon, CalibrationStatus::Missing], true))->count(),
            'awaitingCommissioning' => Equipment::query()->inBranch($branchId)->foodSafetyRelevant()->whereNull('commissioned_at')->count(),
            'permanentRepairOverdue' => MaintenanceRequest::query()->inBranch($branchId)->whereNotNull('follow_up_of_id')->whereNotIn('status', RequestStatus::closedValues())
                ->where('due_at', '<', now())->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function charts(User $user, ?int $branchId): array
    {
        $open = fn () => MaintenanceRequest::query()->visibleTo($user)->inBranch($branchId)->whereNotIn('status', RequestStatus::closedValues());
        $start = today()->subDays(29);
        $days = collect(range(0, 29))->map(fn (int $i) => $start->copy()->addDays($i)->toDateString());
        $perDay = fn (string $column) => MaintenanceRequest::query()->visibleTo($user)->inBranch($branchId)
            ->where($column, '>=', $start)
            ->selectRaw("DATE({$column}) as d, count(*) as c")->groupBy('d')->pluck('c', 'd');
        $created = $perDay('created_at');
        $completed = $perDay('completed_at');

        $byDepartment = $open()->selectRaw('department_id, count(*) as c')->groupBy('department_id')->pluck('c', 'department_id');
        $departments = Department::query()->whereIn('id', $byDepartment->keys())->get()->keyBy('id');

        $buckets = ['<1d' => 0, '1-3d' => 0, '3-7d' => 0, '>7d' => 0];
        foreach ($open()->pluck('created_at') as $createdAt) {
            $hours = $createdAt->diffInHours(now());
            $key = match (true) {
                $hours < 24 => '<1d',
                $hours < 72 => '1-3d',
                $hours < 168 => '3-7d',
                default => '>7d',
            };
            $buckets[$key]++;
        }

        return [
            'trend' => [
                'labels' => $days->map(fn (string $d) => substr($d, 5))->all(),
                'created' => $days->map(fn (string $d) => (int) ($created[$d] ?? 0))->all(),
                'completed' => $days->map(fn (string $d) => (int) ($completed[$d] ?? 0))->all(),
            ],
            'departments' => [
                'labels' => $byDepartment->keys()->map(fn ($id) => $departments[$id]?->localized_name ?? '-')->all(),
                'values' => $byDepartment->values()->all(),
            ],
            'aging' => ['labels' => array_keys($buckets), 'values' => array_values($buckets)],
            'status' => [
                'labels' => collect(RequestStatus::cases())->map(fn (RequestStatus $s) => $s->label())->all(),
                'keys' => collect(RequestStatus::cases())->map(fn (RequestStatus $s) => $s->value)->all(),
            ],
        ];
    }

    /** Polled by the dashboard: counters plus requests created/changed since `since`. */
    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();
        $branchId = Branch::isMulti() ? ($request->integer('branch_id') ?: null) : null;
        $since = $request->date('since')?->setTimezone(config('app.timezone')) ?? now()->subMinute();
        $changes = MaintenanceRequest::with(['equipment', 'department', 'assignedTechnician', 'priority', 'teamMembers.user', 'createdBy'])
            ->visibleTo($user)->inBranch($branchId)
            ->where('updated_at', '>', $since)
            ->orderBy('updated_at')->take(20)->get()
            ->map(fn (MaintenanceRequest $r) => RequestChanged::payload($r, false, $since));

        return response()->json([...$this->counters($user, $branchId), 'changes' => $changes, 'now' => now()->toIso8601String()]);
    }

    /** @return array<string, mixed> */
    private function counters(User $user, ?int $branchId): array
    {
        $requests = fn () => MaintenanceRequest::query()->visibleTo($user)->inBranch($branchId);
        $byStatus = $requests()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $count = fn (array $statuses) => collect($statuses)->sum(fn (RequestStatus $s) => (int) ($byStatus[$s->value] ?? 0));

        return [
            'open' => $count(self::OPEN),
            'inProgress' => $count([RequestStatus::InProgress]),
            'waitingParts' => $count([RequestStatus::WaitingParts]),
            'requestsToday' => $requests()->where('created_at', '>=', Carbon::today())->count(),
            'completedToday' => $requests()->where('completed_at', '>=', Carbon::today())->count(),
            'totalEquipment' => Equipment::query()->inBranch($branchId)->count(),
            'downEquipment' => Equipment::query()->inBranch($branchId)->where('status', EquipmentStatus::Down)->count(),
            'byStatus' => collect(RequestStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)]),
        ];
    }
}
