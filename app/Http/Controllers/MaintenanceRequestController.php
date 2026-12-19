<?php

namespace App\Http\Controllers;

use App\Enums\DepartmentConfirmation;
use App\Enums\EquipmentStatus;
use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Events\RequestChanged;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Models\SparePart;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaintenanceRequestController extends Controller
{
    public function __construct(private RequestWorkflow $workflow) {}

    private const FILTER_KEYS = ['status', 'branch_id', 'department_id', 'user', 'overdue', 'food_safety', 'archived', 'q'];

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->isEmployee()) {
            return redirect()->route('quick.find');
        }
        if ($request->user()->isTechnician()) {
            return redirect()->route('requests.mine');
        }

        $user = $request->user();
        $filters = $this->rememberFilters($request);
        if ($filters instanceof RedirectResponse) {
            return $filters;
        }

        $status = RequestStatus::tryFrom((string) ($filters['status'] ?? ''));
        $departmentId = (int) ($filters['department_id'] ?? 0) ?: null;
        $multiBranch = Branch::isMulti();
        $branchId = $multiBranch ? ((int) ($filters['branch_id'] ?? 0) ?: null) : null;
        $createdBy = trim((string) ($filters['user'] ?? ''));
        $overdue = (bool) ($filters['overdue'] ?? false);
        $foodSafety = (bool) ($filters['food_safety'] ?? false);
        $search = trim((string) ($filters['q'] ?? ''));
        $archived = (bool) ($filters['archived'] ?? false) && $user->can(Permission::RequestsArchiveView->value);

        $base = MaintenanceRequest::query()->visibleTo($user)->archived($archived)->inBranch($branchId)
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($createdBy !== '', fn ($q) => $q->whereHas('createdBy', fn ($u) => $u
                ->where('full_name', 'like', "%{$createdBy}%")->orWhere('username', 'like', "%{$createdBy}%")))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('request_number', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhereHas('equipment', fn ($e) => $e->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))));

        $counts = (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')
            ->mapWithKeys(fn ($c, $status) => [$status instanceof RequestStatus ? $status->value : (string) $status => (int) $c]);
        $overdueCount = (clone $base)->overdue()->count();
        $foodSafetyCount = (clone $base)->where('food_safety_impact', true)->whereNotIn('status', RequestStatus::closedValues())->count();

        $requests = (clone $base)->with(['equipment', 'department', 'createdBy', 'assignedTechnician', 'priority'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($overdue, fn ($q) => $q->overdue())
            ->when($foodSafety, fn ($q) => $q->where('food_safety_impact', true)->whereNotIn('status', RequestStatus::closedValues()))
            ->latest()->latest('id')
            ->paginate(25)->appends($filters);

        $title = match ($user->role) {
            Role::Employee => __('MyRequests'),
            Role::DepartmentManager => __('DepartmentRequests'),
            default => __('AllRequests'),
        };

        return view('requests.index', [
            'requests' => $requests,
            'title' => $title,
            'status' => $status,
            'departmentId' => $departmentId,
            'branchId' => $branchId,
            'branches' => $multiBranch ? Branch::active()->ordered()->get() : collect(),
            'createdBy' => $createdBy,
            'overdue' => $overdue,
            'foodSafety' => $foodSafety,
            'foodSafetyCount' => $foodSafetyCount,
            'archived' => $archived,
            'archivedCount' => $user->can(Permission::RequestsArchiveView->value) ? MaintenanceRequest::query()->visibleTo($user)->archived()->count() : 0,
            'search' => $search,
            'filters' => $filters,
            'counts' => $counts,
            'overdueCount' => $overdueCount,
            'technicians' => $request->user()->canManage() ? User::query()->assignable()->orderBy('full_name')->get(['id', 'full_name']) : collect(),
            'departments' => Department::query()->where('is_active', true)->inBranch($branchId)->ordered()->get(),
        ]);
    }

    /**
     * Keeps the last used filters in the session so coming back to the list restores them; an explicit
     * `reset` query clears them. Returns a redirect when stored filters should be re-applied.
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

        $given = array_filter($request->only(self::FILTER_KEYS), fn ($v) => $v !== null && $v !== '');
        if ($given === [] && ! $request->hasAny(self::FILTER_KEYS) && ! $request->has('page') && ! $request->boolean('all')) {
            $saved = $request->session()->get($key, []);
            if ($saved !== []) {
                return redirect()->route('requests.index', $saved);
            }
        }

        $request->session()->put($key, $given);

        return array_map(fn ($v) => (string) $v, $given);
    }

    public function mine(Request $request): View
    {
        $user = $request->user();
        $active = [RequestStatus::Assigned, RequestStatus::Accepted, RequestStatus::InProgress, RequestStatus::WaitingParts];

        return view('requests.mine', [
            'tasks' => MaintenanceRequest::with(['equipment', 'department', 'priority'])
                ->assignedTo($user->id)
                ->whereIn('status', $active)
                ->orderByRaw('case when due_at is not null and due_at < ? then 0 else 1 end', [now()])
                ->orderByRaw(Priority::rankSql().' desc')->orderBy('due_at')->orderBy('assigned_at')
                ->get(),
            'recentDone' => MaintenanceRequest::with(['equipment', 'department', 'priority'])
                ->assignedTo($user->id)
                ->whereIn('status', [RequestStatus::Completed, RequestStatus::Closed])
                ->latest('completed_at')->take(5)->get(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->isEmployee()) {
            return redirect()->route('quick.find');
        }
        if ($user->isTechnician()) {
            return redirect()->route('requests.mine');
        }

        return view('requests.create', [
            'departments' => Department::query()->where('is_active', true)
                ->when($user->role === Role::Employee && $user->department_id, fn ($q) => $q->whereKey($user->department_id))
                ->get(),
            'equipment' => Equipment::query()->with('department')->where('status', '!=', EquipmentStatus::OutOfService)->orderBy('code')->get(),
            'selectedEquipment' => $request->integer('equipment_id') ?: null,
            'defaultDepartment' => $user->department_id,
            'priorities' => Priority::activeOrdered(),
            'defaultPriority' => Priority::default(),
            'faultTypes' => FaultType::query()->active()->ordered()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isTechnician(), 403);
        $data = $request->validate([
            'department_id' => ['required', Rule::exists('departments', 'id')->where('is_active', true)],
            'equipment_id' => ['nullable', 'exists:equipment,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'priority_id' => ['required', Rule::exists('priorities', 'id')->where('is_active', true)],
            'fault_type_id' => ['nullable', Rule::exists('fault_types', 'id')->where('is_active', true)],
            'food_safety_impact' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => FileUploadService::rules(),
        ]);

        if ($user->role === Role::Employee && $user->department_id && (int) $data['department_id'] !== $user->department_id) {
            abort(403);
        }

        $equipment = isset($data['equipment_id']) ? Equipment::find($data['equipment_id']) : null;
        $maintenanceRequest = $this->workflow->create(
            $user,
            $equipment,
            $equipment?->department_id ?? (int) $data['department_id'],
            trim($data['description']),
            Priority::findOrFail($data['priority_id']),
            $request->file('files', []),
            faultTypeId: isset($data['fault_type_id']) ? (int) $data['fault_type_id'] : null,
            foodSafetyImpact: $request->boolean('food_safety_impact'),
            location: $data['location'] ?? null,
        );

        return redirect()->route('requests.show', $maintenanceRequest)->with('ok', 'Saved');
    }

    public function show(Request $request, MaintenanceRequest $maintenanceRequest): View
    {
        $user = $request->user();
        abort_unless($maintenanceRequest->isVisibleTo($user), 403);

        $maintenanceRequest->load([
            'equipment', 'department', 'createdBy', 'assignedTechnician', 'attachments', 'priority', 'faultType', 'faultCause', 'postponeReason', 'repairAction',
            'timeline' => fn ($q) => $q->with('changedBy')->orderBy('changed_at')->orderBy('id'),
            'teamMembers.user',
            'partsUsed.sparePart', 'checklistResults.checklistItem', 'plan.checklist.items',
            'releasedBy', 'followUpOf', 'followUps' => fn ($q) => $q->latest(),
        ]);

        $category = $maintenanceRequest->equipment?->category;
        $technicians = $user->canManage()
            ? User::query()->assignable()->orderBy('full_name')->get()
                ->sortByDesc(fn (User $t) => $category !== null && $t->specialty === $category)->values()
            : collect();

        return view('requests.show', [
            'mr' => $maintenanceRequest,
            'user' => $user,
            'technicians' => $technicians,
            'suggested' => $technicians->first(fn (User $t) => $category !== null && $t->specialty === $category),
            'spareParts' => SparePart::query()
                ->when($maintenanceRequest->equipment?->food_contact, fn ($q) => $q->where('is_food_grade', true))
                ->orderBy('name')->get(),
            'checklist' => $maintenanceRequest->plan?->checklist,
            'faultTypes' => FaultType::query()->active()->ordered()->get(),
            'faultCauses' => FaultCause::query()->active()->ordered()->get(),
            'repairActions' => RepairAction::query()->active()->ordered()->get(),
            'postponeReasons' => PostponeReason::query()->active()->ordered()->get(),
        ]);
    }

    public function edit(MaintenanceRequest $maintenanceRequest): View
    {
        return view('requests.edit', [
            'mr' => $maintenanceRequest,
            'departments' => Department::query()->where('is_active', true)->orWhereKey($maintenanceRequest->department_id)->get(),
            'equipment' => Equipment::query()->with('department')->orderBy('code')->get(),
            'statuses' => RequestStatus::cases(),
            'priorities' => Priority::query()->active()->orWhereKey($maintenanceRequest->priority_id)->ordered()->get(),
            'faultTypes' => FaultType::query()->active()->orWhereKey($maintenanceRequest->fault_type_id)->ordered()->get(),
            'faultCauses' => FaultCause::query()->active()->orWhereKey($maintenanceRequest->fault_cause_id)->ordered()->get(),
            'repairActions' => RepairAction::query()->active()->orWhereKey($maintenanceRequest->repair_action_id)->ordered()->get(),
            'postponeReasons' => PostponeReason::query()->active()->orWhereKey($maintenanceRequest->postpone_reason_id)->ordered()->get(),
        ]);
    }

    /** Admin-only correction of any request field, including a direct status change, in every status. */
    public function update(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(RequestStatus::class)],
            'department_id' => ['required', 'exists:departments,id'],
            'equipment_id' => ['nullable', 'exists:equipment,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'priority_id' => ['required', 'exists:priorities,id'],
            'fault_type_id' => ['nullable', 'exists:fault_types,id'],
            'fault_cause_id' => ['nullable', 'exists:fault_causes,id'],
            'repair_action_id' => ['nullable', 'exists:repair_actions,id'],
            'postpone_reason_id' => ['nullable', 'exists:postpone_reasons,id'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
            'technician_notes' => ['nullable', 'string', 'max:2000'],
            'loaded_at' => ['required', 'string'],
        ]);
        if ($maintenanceRequest->updated_at?->format('Y-m-d H:i:s') !== $data['loaded_at']) {
            return redirect()->route('requests.edit', $maintenanceRequest)->withErrors(['loaded_at' => __('Error_StateChanged')]);
        }
        $admin = $request->user();
        $to = RequestStatus::from($data['status']);
        $equipment = isset($data['equipment_id']) ? Equipment::find($data['equipment_id']) : null;
        $data['department_id'] = $equipment?->department_id ?? (int) $data['department_id'];
        $data['description'] = trim($data['description']);
        $data['food_safety_impact'] = $request->boolean('food_safety_impact');
        unset($data['status'], $data['loaded_at']);

        $from = $maintenanceRequest->status;
        $maintenanceRequest->fill($data);
        $changed = array_keys($maintenanceRequest->getDirty());
        if ($maintenanceRequest->isDirty('equipment_id')) {
            $maintenanceRequest->forceFill(['released_at' => null, 'released_by_id' => null, 'release_checklist' => null, 'release_notes' => null, 'preventive_maintenance_plan_id' => null]);
        }
        if ($to !== $from) {
            $changed[] = 'status';
            $maintenanceRequest->status = $to;
            $maintenanceRequest->forceFill(match ($to) {
                RequestStatus::Completed => ['completed_at' => $maintenanceRequest->completed_at ?? now()],
                RequestStatus::Closed => ['closed_at' => $maintenanceRequest->closed_at ?? now()],
                RequestStatus::Cancelled => ['cancelled_at' => now(), 'cancelled_by_id' => $admin->id],
                default => [],
            });
            if ($from === RequestStatus::Cancelled) {
                $maintenanceRequest->forceFill(['cancelled_at' => null, 'cancelled_by_id' => null, 'cancel_reason' => null]);
            }
            if (! in_array($to, RequestStatus::closed(), true)) {
                $maintenanceRequest->archived_at = null;
            }
        }

        if ($changed === []) {
            return $this->back($maintenanceRequest);
        }

        $summary = __('RequestEdited').': '.collect($changed)->map(fn (string $field) => __('EditField_'.$field))->implode(', ');
        DB::transaction(function () use ($maintenanceRequest, $from, $to, $admin, $summary) {
            $maintenanceRequest->save();
            $maintenanceRequest->timeline()->create([
                'status_from' => $from,
                'status_to' => $to,
                'changed_by_id' => $admin->id,
                'changed_at' => now(),
                'note' => $summary,
            ]);
        });
        ActivityLog::record('request_edited', $maintenanceRequest, $maintenanceRequest->request_number.' — '.$summary, $admin);
        RequestChanged::dispatch($maintenanceRequest->load(['equipment', 'department', 'assignedTechnician', 'priority']), false, $from === $to ? null : $from);

        return $this->back($maintenanceRequest)->with('ok', __('Saved'));
    }

    public function review(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        if (in_array($maintenanceRequest->status, [RequestStatus::New, RequestStatus::Reopened], true)) {
            $this->workflow->transition($maintenanceRequest, RequestStatus::UnderReview, $request->user());
        }

        return $this->back($maintenanceRequest);
    }

    public function assign(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => ['required', Rule::exists('users', 'id')->whereIn('role', User::assignableRoles())->where('is_active', true)->where(fn ($query) => $query->where('is_developer', false))],
            'technician_ids' => ['nullable', 'array', 'max:100'],
            'technician_ids.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->whereIn('role', User::assignableRoles())->where('is_active', true)->where(fn ($query) => $query->where('is_developer', false))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (in_array($maintenanceRequest->status, [RequestStatus::New, RequestStatus::UnderReview, RequestStatus::Reopened], true)) {
            DB::transaction(function () use ($maintenanceRequest, $request, $data) {
                $this->workflow->assign($maintenanceRequest, User::findOrFail($data['technician_id']), $request->user(), $data['note'] ?? null);
                $this->workflow->updateTeam($maintenanceRequest, $request->user(), $data['technician_ids'] ?? []);
            });
        }

        return $this->back($maintenanceRequest);
    }

    public function accept(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->authorizeTechnician($request, $maintenanceRequest);
        if ($maintenanceRequest->status === RequestStatus::Assigned) {
            $note = $this->note($request);
            $maintenanceRequest->accepted_at = now();
            $this->workflow->transition($maintenanceRequest, RequestStatus::Accepted, $request->user(), $note);
        }

        return $this->back($maintenanceRequest);
    }

    public function team(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'technician_ids' => ['nullable', 'array', 'max:100'],
            'technician_ids.*' => ['required', 'integer', 'distinct'],
            'lead_id' => ['nullable', 'integer'],
        ]);
        $this->workflow->updateTeam($maintenanceRequest, $request->user(), $data['technician_ids'] ?? [], isset($data['lead_id']) ? (int) $data['lead_id'] : null);

        return $this->back($maintenanceRequest);
    }

    public function participate(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->workflow->confirmParticipation($maintenanceRequest, $request->user());

        return $this->back($maintenanceRequest);
    }

    /** One tap for the technician: accept the assignment and start working on it right away. */
    public function acceptStart(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->authorizeTechnician($request, $maintenanceRequest);
        if ($maintenanceRequest->status === RequestStatus::Assigned) {
            $maintenanceRequest->accepted_at = now();
            $this->workflow->transition($maintenanceRequest, RequestStatus::Accepted, $request->user());
            $maintenanceRequest->started_at ??= now();
            $this->workflow->transition($maintenanceRequest, RequestStatus::InProgress, $request->user(), $this->note($request));
        }

        return $this->back($maintenanceRequest);
    }

    /** Any party who can see the request may leave a comment; everyone else involved is notified. */
    public function comment(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->isVisibleTo($request->user()), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        if (! in_array($maintenanceRequest->status, [RequestStatus::Cancelled], true)) {
            $this->workflow->comment($maintenanceRequest, $request->user(), trim($data['note']));
        }

        return $this->back($maintenanceRequest);
    }

    public function start(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->authorizeTechnician($request, $maintenanceRequest);
        if ($maintenanceRequest->status === RequestStatus::Accepted) {
            $note = $this->note($request);
            $maintenanceRequest->started_at ??= now();
            $this->workflow->transition($maintenanceRequest, RequestStatus::InProgress, $request->user(), $note);
        }

        return $this->back($maintenanceRequest);
    }

    public function addNote(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->hasTechnician($request->user()), 403);
        $note = $this->note($request);
        $active = [RequestStatus::Accepted, RequestStatus::InProgress, RequestStatus::WaitingParts];
        if ($note !== null && in_array($maintenanceRequest->status, $active, true)) {
            $this->workflow->transition($maintenanceRequest, $maintenanceRequest->status, $request->user(), $note);
        }

        return $this->back($maintenanceRequest);
    }

    public function waitParts(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->authorizeTechnician($request, $maintenanceRequest);
        $data = $request->validate(RequestWorkflow::postponeRules());
        if ($maintenanceRequest->status === RequestStatus::InProgress) {
            $this->workflow->postpone($maintenanceRequest, $request->user(), $data['postpone_reason_id'] ?? null, $data['note'] ?? null);
        }

        return $this->back($maintenanceRequest);
    }

    public function resume(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->authorizeTechnician($request, $maintenanceRequest);
        if ($maintenanceRequest->status === RequestStatus::WaitingParts) {
            $this->workflow->transition($maintenanceRequest, RequestStatus::InProgress, $request->user());
        }

        return $this->back($maintenanceRequest);
    }

    public function complete(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->authorizeTechnician($request, $maintenanceRequest);
        if (! in_array($maintenanceRequest->status, [RequestStatus::InProgress, RequestStatus::WaitingParts], true)) {
            return $this->back($maintenanceRequest);
        }

        $data = $request->validate([
            'fault_type_id' => ['nullable', Rule::exists('fault_types', 'id')->where('is_active', true)],
            'fault_cause_id' => ['nullable', Rule::exists('fault_causes', 'id')->where('is_active', true)],
            ...RequestWorkflow::resolutionRules(),
            'worked_technician_ids' => ['nullable', 'array', 'min:1', 'max:100'],
            'worked_technician_ids.*' => ['required', 'integer', 'distinct'],
            'technician_notes' => ['nullable', 'string', 'max:2000'],
            'cost_labor' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'parts' => ['nullable', 'array'],
            'parts.*.spare_part_id' => ['nullable', 'integer', 'exists:spare_parts,id'],
            'parts.*.quantity' => ['nullable', 'integer', 'min:0'],
            'is_temporary_repair' => ['nullable', 'boolean'],
            'permanent_repair_due' => ['nullable', 'required_if_accepted:is_temporary_repair', 'date', 'after:'.today()->toDateString()],
        ]);

        $parts = [];
        foreach ($data['parts'] ?? [] as $line) {
            if (! empty($line['spare_part_id']) && ! empty($line['quantity'])) {
                $parts[(int) $line['spare_part_id']] = ($parts[(int) $line['spare_part_id']] ?? 0) + (int) $line['quantity'];
            }
        }

        $checklist = [];
        foreach ($maintenanceRequest->plan?->checklist?->items ?? [] as $item) {
            $checklist[$item->id] = [
                'compliant' => $request->boolean('check.'.$item->id),
                'note' => $request->input('check_note.'.$item->id),
            ];
        }

        $repairActionId = isset($data['repair_action_id']) ? (int) $data['repair_action_id'] : null;
        $laborCost = $request->user()->isTechnician() ? 0.0 : (float) ($data['cost_labor'] ?? 0);
        $this->workflow->complete($maintenanceRequest->load(['equipment', 'plan', 'assignedTechnician']), $request->user(),
            RequestWorkflow::resolutionText($repairActionId, $data['resolution_notes'] ?? null), $data['technician_notes'] ?? null, $laborCost, $parts, $checklist,
            isset($data['fault_type_id']) ? (int) $data['fault_type_id'] : null,
            isset($data['fault_cause_id']) ? (int) $data['fault_cause_id'] : null,
            $request->boolean('is_temporary_repair'),
            $request->boolean('is_temporary_repair') ? Carbon::parse($data['permanent_repair_due']) : null,
            $data['worked_technician_ids'] ?? null,
            $repairActionId);

        return $this->back($maintenanceRequest);
    }

    /** Labor cost is kept off the technician's completion form; the admin records it afterwards. */
    public function laborCost(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate(['cost_labor' => ['required', 'numeric', 'min:0', 'max:9999999']]);
        if ($maintenanceRequest->status === RequestStatus::Cancelled) {
            return $this->back($maintenanceRequest);
        }

        $maintenanceRequest->update(['cost_labor' => $data['cost_labor']]);
        ActivityLog::record('request_labor_cost', $maintenanceRequest,
            $maintenanceRequest->request_number.': '.number_format((float) $data['cost_labor'], 2));

        return $this->back($maintenanceRequest)->with('ok', __('Saved'));
    }

    /** Post-maintenance release sign-off for food-contact equipment (manager / food-safety officer / admin). */
    public function release(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($maintenanceRequest->canRelease($user), 403);
        $maintenanceRequest->load('equipment');
        if ($maintenanceRequest->status !== RequestStatus::Completed || ! $maintenanceRequest->requiresRelease() || $maintenanceRequest->isReleased()) {
            return $this->back($maintenanceRequest);
        }

        $data = $request->validate([
            'release' => ['nullable', 'array'],
            'release.*' => ['boolean'],
            'release_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $checklist = [];
        foreach (MaintenanceRequest::RELEASE_CHECKLIST as $item) {
            $checklist[$item] = $request->boolean('release.'.$item);
        }

        $this->workflow->release($maintenanceRequest, $user, $checklist, $data['release_notes'] ?? null);

        return $this->back($maintenanceRequest)->with('ok', __('ReleaseSigned'));
    }

    public function foodSafety(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canApproveFoodSafety(), 403);
        $data = $request->validate([
            'affected_product' => ['nullable', 'string', 'max:500'],
            'food_safety_decision' => ['required', 'string', 'max:1000'],
        ]);

        $this->workflow->recordFoodSafetyDecision($maintenanceRequest, $user, $data['affected_product'] ?? null, $data['food_safety_decision']);

        return $this->back($maintenanceRequest)->with('ok', __('Saved'));
    }

    public function confirm(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->isRequesterSide($request->user()), 403);
        if ($maintenanceRequest->status === RequestStatus::Completed) {
            $resolved = $request->boolean('resolved');
            $maintenanceRequest->department_confirmation = $resolved ? DepartmentConfirmation::Resolved : DepartmentConfirmation::NotResolved;
            $this->workflow->transition($maintenanceRequest, $resolved ? RequestStatus::Closed : RequestStatus::Reopened, $request->user());
        }

        return $this->back($maintenanceRequest);
    }

    /** Coordinator/admin bulk action over the selected rows; rows in a non-eligible state are skipped. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['assign', 'cancel', 'close'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'technician_id' => ['required_if:action,assign', 'nullable', Rule::exists('users', 'id')->whereIn('role', User::assignableRoles())->where('is_active', true)->where(fn ($query) => $query->where('is_developer', false))],
            'note' => ['required_if:action,cancel', 'nullable', 'string', 'max:1000'],
        ], ['note.required_if' => __('CancelReasonRequired')]);

        $user = $request->user();
        if ($data['action'] === 'cancel') {
            abort_unless($user->can(Permission::RequestsCancel->value), 403);
        }
        $technician = $data['action'] === 'assign' ? User::findOrFail($data['technician_id']) : null;
        $done = 0;
        $requests = MaintenanceRequest::query()->visibleTo($user)->whereIn('id', $data['ids'])->get();
        foreach ($requests as $mr) {
            try {
                $done += (int) match ($data['action']) {
                    'assign' => $this->bulkAssign($mr, $technician, $user, $data['note'] ?? null),
                    'cancel' => $mr->canCancel($user) && $this->cancelRequest($mr, $user, trim($data['note'])),
                    'close' => $this->bulkTransition($mr, RequestStatus::Closed, [RequestStatus::Completed, RequestStatus::Reopened], $user, $data['note'] ?? null),
                };
            } catch (ValidationException) {
                // concurrent change — leave the row as-is and report it as skipped
            }
        }

        return redirect()->route('requests.index')->with('ok', __('BulkDone', ['count' => $done, 'skipped' => count($data['ids']) - $done]));
    }

    private function bulkAssign(MaintenanceRequest $mr, User $technician, User $by, ?string $note): bool
    {
        if (! in_array($mr->status, [RequestStatus::New, RequestStatus::UnderReview, RequestStatus::Reopened], true)) {
            return false;
        }
        $this->workflow->assign($mr, $technician, $by, $note);

        return true;
    }

    /** @param  list<RequestStatus>  $eligible */
    private function bulkTransition(MaintenanceRequest $mr, RequestStatus $to, array $eligible, User $by, ?string $note): bool
    {
        if (! in_array($mr->status, $eligible, true)) {
            return false;
        }
        if ($to === RequestStatus::Closed) {
            $mr->closed_at = now();
        }
        $this->workflow->transition($mr, $to, $by, $note);

        return true;
    }

    public function close(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        if (in_array($maintenanceRequest->status, [RequestStatus::Completed, RequestStatus::Reopened], true)) {
            $maintenanceRequest->closed_at = now();
            $this->workflow->transition($maintenanceRequest, RequestStatus::Closed, $request->user());
        }

        return $this->back($maintenanceRequest);
    }

    public function reopen(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($maintenanceRequest->canReopen($user), 403);
        $maintenanceRequest->fill([
            'closed_at' => null, 'completed_at' => null, 'archived_at' => null,
            'cancelled_at' => null, 'cancelled_by_id' => null, 'cancel_reason' => null,
            'department_confirmation' => DepartmentConfirmation::Pending,
        ]);
        $this->workflow->transition($maintenanceRequest, RequestStatus::Reopened, $user, $this->note($request));

        return $this->back($maintenanceRequest);
    }

    public function cancel(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($maintenanceRequest->canCancel($user), 403);
        $reason = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => __('CancelReasonRequired')])['note'];
        $this->cancelRequest($maintenanceRequest, $user, trim($reason));

        return $this->back($maintenanceRequest);
    }

    /** Admin only: permanently deletes a cancelled request with its timeline and uploaded files. */
    public function destroy(MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $files = collect();
        $error = DB::transaction(function () use ($maintenanceRequest, &$files): ?string {
            $locked = MaintenanceRequest::query()->lockForUpdate()->findOrFail($maintenanceRequest->id);
            $error = match (true) {
                $locked->status !== RequestStatus::Cancelled => 'Error_DeleteOnlyCancelled',
                $locked->partsUsed()->exists() => 'Error_RequestHasParts',
                $locked->hasOpenFollowUp() => 'Error_RequestHasOpenFollowUp',
                default => null,
            };
            if ($error === null) {
                $files = $locked->attachments()->pluck('file_url');
                $locked->delete();
                ActivityLog::record('request_deleted', null, $locked->request_number);
            }

            return $error;
        });

        if ($error !== null) {
            return $this->back($maintenanceRequest)->with('err', __($error));
        }

        foreach ($files as $url) {
            if (str_starts_with((string) $url, '/uploads/')) {
                File::delete(public_path(ltrim($url, '/')));
            }
        }
        File::deleteDirectory(public_path('uploads/requests/'.$maintenanceRequest->id));

        return redirect()->route('requests.index')->with('ok', __('RequestDeleted'));
    }

    private function cancelRequest(MaintenanceRequest $mr, User $by, string $reason): bool
    {
        $mr->fill(['cancelled_at' => now(), 'cancelled_by_id' => $by->id, 'cancel_reason' => mb_substr($reason, 0, 1000)]);
        $this->workflow->transition($mr, RequestStatus::Cancelled, $by, $reason);

        return true;
    }

    private function authorizeTechnician(Request $request, MaintenanceRequest $maintenanceRequest): void
    {
        abort_unless($maintenanceRequest->isLeadTechnician($request->user()), 403);
    }

    private function note(Request $request): ?string
    {
        $note = trim((string) $request->input('note'));

        return $note === '' ? null : mb_substr($note, 0, 1000);
    }

    private function back(MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        return redirect()->route('requests.show', $maintenanceRequest);
    }
}
