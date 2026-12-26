<?php

namespace App\Services;

use App\Enums\DepartmentConfirmation;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Events\RequestChanged;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\Setting;
use App\Models\User;
use App\Services\Requests\CompletesRequests;
use App\Services\Requests\ManagesTeam;
use App\Services\Requests\RequestNotifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RequestWorkflow
{
    use CompletesRequests;
    use ManagesTeam;

    private const STEPS = [
        'accept' => [RequestStatus::Assigned, RequestStatus::Accepted],
        'accept-start' => [RequestStatus::Assigned, RequestStatus::Accepted],
        'start' => [RequestStatus::Accepted, RequestStatus::InProgress],
        'wait-parts' => [RequestStatus::InProgress, RequestStatus::WaitingParts],
        'resume' => [RequestStatus::WaitingParts, RequestStatus::InProgress],
    ];

    private const TECHNICIAN_STATUSES = [RequestStatus::Accepted, RequestStatus::InProgress, RequestStatus::WaitingParts, RequestStatus::Completed];

    public function __construct(private FileUploadService $files, private RequestNotifier $notifier) {}

    /**
     * Files a request from the validated input of any of the forms.
     *
     * @param  array{description: string, department_id?: int|string|null, location?: ?string, priority_id?: int|string|null, fault_type_id?: int|string|null, food_safety_impact?: mixed}  $data
     * @param  array<int, UploadedFile|null>  $files
     */
    public function report(User $user, ?Equipment $equipment, array $data, array $files = []): MaintenanceRequest
    {
        abort_if($user->isEmployee() && $user->department_id !== null && isset($data['department_id'])
            && (int) $data['department_id'] !== $user->department_id, 403);

        return $this->create($user, $equipment, $equipment?->department_id ?? (int) $data['department_id'], trim($data['description']),
            isset($data['priority_id']) ? Priority::findOrFail($data['priority_id']) : Priority::default(), array_filter($files),
            faultTypeId: isset($data['fault_type_id']) ? (int) $data['fault_type_id'] : null,
            foodSafetyImpact: (bool) ($data['food_safety_impact'] ?? false), location: $data['location'] ?? null);
    }

    /**
     * A fault on CCP/oPRP or critical equipment always affects food safety, and any food-safety fault gets the critical priority.
     * Planned maintenance is not a fault and keeps its own priority.
     *
     * @param  list<UploadedFile>  $files
     */
    public function create(?User $user, ?Equipment $equipment, int $departmentId, string $description,
        Priority $priority, array $files = [], bool $preventive = false, ?int $planId = null, ?int $faultTypeId = null,
        bool $foodSafetyImpact = false, ?int $followUpOfId = null, ?Carbon $dueAt = null, ?string $location = null): MaintenanceRequest
    {
        $foodSafetyImpact = $foodSafetyImpact || (! $preventive && ($equipment?->autoEscalatesFoodSafety() ?? false));
        $critical = $foodSafetyImpact ? Priority::criticalForFoodSafety() : null;
        $escalationNote = null;
        if ($critical !== null && $critical->rank > $priority->rank) {
            $escalationNote = str_replace('{0}', $priority->label(), __('FoodSafetyEscalatedNote'));
            $priority = $critical;
        }

        $request = DB::transaction(function () use ($user, $equipment, $departmentId, $description, $priority, $preventive, $planId, $faultTypeId, $foodSafetyImpact, $followUpOfId, $dueAt, $escalationNote, $location) {
            $request = MaintenanceRequest::create([
                'equipment_id' => $equipment?->id,
                'department_id' => $departmentId,
                'created_by_id' => $user?->id ?? User::query()->where('role', Role::Admin)->value('id'),
                'description' => $description,
                'location' => $equipment === null && filled($location) ? trim($location) : null,
                'priority_id' => $priority->id,
                'due_at' => $dueAt ?? ($priority->sla_hours ? now()->addHours((int) $priority->sla_hours) : null),
                'fault_type_id' => $faultTypeId,
                'status' => RequestStatus::New,
                'is_under_warranty' => $equipment?->isUnderWarranty() ?? false,
                'is_preventive' => $preventive,
                'preventive_maintenance_plan_id' => $planId,
                'food_safety_impact' => $foodSafetyImpact,
                'follow_up_of_id' => $followUpOfId,
            ]);
            $this->record($request, null, RequestStatus::New, $user, $escalationNote);

            return $request;
        });

        foreach (array_slice($files, 0, 5) as $file) {
            $saved = $this->files->save($file, 'requests/'.$request->id);
            if ($saved !== null) {
                $request->attachments()->create(['file_url' => $saved['url'], 'file_name' => mb_substr($saved['name'], 0, 200), 'uploaded_by_id' => $user?->id]);
            }
        }

        $request->setRelation('equipment', $equipment)->setRelation('priority', $priority);
        ActivityLog::record('request_created', $request, $request->request_number.' — '.Str::limit($description, 80), $user);
        $this->notifier->created($request, $user ?? Auth::user());

        if (Setting::bool(Setting::AUTO_ASSIGN)) {
            $this->autoAssign($request);
        }

        return $request;
    }

    public function transition(MaintenanceRequest $request, RequestStatus $to, ?User $by, ?string $note = null): void
    {
        $from = $request->status;
        if ($to === RequestStatus::Closed && $from !== $to && $request->requiresRelease() && ! $request->isReleased()) {
            throw ValidationException::withMessages(['release' => __('Error_ReleaseRequired')]);
        }

        DB::transaction(function () use ($request, $from, $to, $by, $note) {
            $current = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($current->status !== $from) {
                throw ValidationException::withMessages(['status' => __('Error_StateChanged')]);
            }
            if ($by?->isTechnician() && ($from === $to || in_array($to, self::TECHNICIAN_STATUSES, true))) {
                abort_unless($from === $to ? $current->hasTechnician($by) : $current->isLeadTechnician($by), 403);
            }
            if ($to === RequestStatus::Accepted && $request->assigned_technician_id !== null) {
                $member = $request->teamMembers()->firstOrNew(['user_id' => $request->assigned_technician_id]);
                $member->fill(['confirmed_at' => $member->confirmed_at ?? now()])->save();
                $request->unsetRelation('teamMembers');
            }

            $request->fill($from === $to ? [] : match ($to) {
                RequestStatus::Accepted => ['accepted_at' => now()],
                RequestStatus::InProgress => ['started_at' => $request->started_at ?? now()],
                RequestStatus::Closed => [
                    'closed_at' => now(),
                    'completed_at' => $request->completed_at ?? $request->timeline()->where('status_to', RequestStatus::Completed)->max('changed_at'),
                ],
                default => [],
            });
            $request->status = $to;
            $request->touch();
            $this->record($request, $from, $to, $by, $note);
        });

        ActivityLog::record('request_transition', $request, $request->request_number.': '.$from->value.' → '.$to->value, $by);
        $this->notifier->changed($request, $from, $to, $by, $note);
    }

    public function comment(MaintenanceRequest $request, User $by, string $note): void
    {
        $this->transition($request, $request->status, $by, $note);
    }

    public function step(MaintenanceRequest $request, string $step, User $by, ?string $note = null, ?int $postponeReasonId = null): bool
    {
        [$from, $to] = self::STEPS[$step];
        if ($request->status !== $from) {
            return false;
        }

        if ($step === 'accept-start') {
            $this->transition($request, $to, $by);
            $to = RequestStatus::InProgress;
        }
        if ($step === 'wait-parts') {
            $reason = PostponeReason::query()->find($postponeReasonId);
            $request->postpone_reason_id = $reason?->id;
            $note = self::labelledNote($reason?->localized_name, $note);
        }
        $this->transition($request, $to, $by, $note);

        return true;
    }

    public function close(MaintenanceRequest $request, User $by, ?string $note = null): bool
    {
        if (! in_array($request->status, [RequestStatus::Completed, RequestStatus::Reopened], true)) {
            return false;
        }
        $this->transition($request, RequestStatus::Closed, $by, $note);

        return true;
    }

    public function cancel(MaintenanceRequest $request, User $by, string $reason): void
    {
        $request->fill(['cancelled_at' => now(), 'cancelled_by_id' => $by->id, 'cancel_reason' => trim($reason)]);
        $this->transition($request, RequestStatus::Cancelled, $by, $reason);
    }

    public function reopen(MaintenanceRequest $request, User $by, ?string $note = null, DepartmentConfirmation $confirmation = DepartmentConfirmation::Pending): void
    {
        $request->clearClosure()->department_confirmation = $confirmation;
        $this->transition($request, RequestStatus::Reopened, $by, $note);
    }

    public function confirm(MaintenanceRequest $request, User $by, bool $resolved, ?string $note = null): void
    {
        if (! $resolved) {
            $this->reopen($request, $by, $note, DepartmentConfirmation::NotResolved);

            return;
        }
        $request->department_confirmation = DepartmentConfirmation::Resolved;
        $this->transition($request, RequestStatus::Closed, $by, $note);
    }

    /**
     * Admin correction of any field, including the status; false when nothing changed.
     *
     * @param  array<string, mixed>  $data
     */
    public function correct(MaintenanceRequest $request, array $data, RequestStatus $to, User $admin): bool
    {
        $from = $request->status;
        $changed = array_keys($request->fill($data)->getDirty());
        if ($request->isDirty('equipment_id')) {
            $request->unsetRelation('equipment')->fill([
                'released_at' => null, 'released_by_id' => null, 'release_checklist' => null, 'release_notes' => null, 'preventive_maintenance_plan_id' => null,
                'is_under_warranty' => $request->equipment?->isUnderWarranty() ?? false,
            ]);
        }
        if ($to !== $from) {
            $changed[] = 'status';
            $wasOpen = $request->isOpen();
            $request->status = $to;
            if ($request->isOpen() && ! $wasOpen) {
                $request->clearClosure();
            } elseif (! $request->isOpen()) {
                $cancelled = $to === RequestStatus::Cancelled;
                $request->fill([
                    'completed_at' => $to === RequestStatus::Completed ? $request->completed_at ?? now() : $request->completed_at,
                    'closed_at' => $to === RequestStatus::Closed ? $request->closed_at ?? now() : null,
                    'cancelled_at' => $cancelled ? now() : null,
                    'cancelled_by_id' => $cancelled ? $admin->id : null,
                    'cancel_reason' => $cancelled ? $request->cancel_reason : null,
                ]);
            }
        }
        if ($changed === []) {
            return false;
        }

        $summary = __('RequestEdited').': '.implode(', ', array_map(fn (string $field) => __('EditField_'.$field), $changed));
        DB::transaction(function () use ($request, $from, $to, $admin, $summary) {
            $request->save();
            $this->record($request, $from, $to, $admin, $summary);
        });
        ActivityLog::record('request_edited', $request, $request->request_number.' — '.$summary, $admin);
        RequestChanged::dispatch($request->unsetRelations(), false, $from === $to ? null : $from);

        return true;
    }

    /**
     * Signs food-contact equipment back into production; every point must be ticked before the request can close.
     *
     * @param  array<string, mixed>  $checklist  item key => confirmed
     */
    public function release(MaintenanceRequest $request, User $by, array $checklist, ?string $notes): void
    {
        foreach (MaintenanceRequest::RELEASE_CHECKLIST as $item) {
            if (empty($checklist[$item])) {
                throw ValidationException::withMessages(['release' => __('Error_ReleaseChecklistIncomplete')]);
            }
        }

        $notes = filled($notes) ? trim($notes) : null;
        $request->fill([
            'released_at' => now(),
            'released_by_id' => $by->id,
            'release_checklist' => array_fill_keys(MaintenanceRequest::RELEASE_CHECKLIST, true),
            'release_notes' => $notes,
        ]);
        $this->comment($request, $by, self::labelledNote(__('ReleaseSignedNote'), $notes));
        ActivityLog::record('request_released', $request, $request->request_number.' — '.$by->full_name, $by);
    }

    public function recordFoodSafetyDecision(MaintenanceRequest $request, User $by, ?string $affectedProduct, string $decision): void
    {
        $request->fill([
            'food_safety_impact' => true,
            'affected_product' => filled($affectedProduct) ? trim($affectedProduct) : null,
            'food_safety_decision' => trim($decision),
        ]);
        $this->comment($request, $by, __('FoodSafetyDecisionNote').': '.trim($decision));
        ActivityLog::record('food_safety_decision', $request, $request->request_number.' — '.Str::limit($decision, 80), $by);
    }

    public function escalateOverdue(): int
    {
        $overdue = MaintenanceRequest::with(['equipment', 'department', 'assignedTechnician', 'priority'])
            ->overdue()->whereNull('escalated_at')->orderBy('due_at')->get();
        foreach ($overdue as $request) {
            $request->update(['escalated_at' => now()]);
            $this->notifier->overdue($request);
        }

        return $overdue->count();
    }

    private function record(MaintenanceRequest $request, ?RequestStatus $from, RequestStatus $to, ?User $by, ?string $note): void
    {
        $request->timeline()->create([
            'status_from' => $from,
            'status_to' => $to,
            'changed_by_id' => $by?->id,
            'changed_at' => now(),
            'note' => filled($note) ? mb_substr(trim($note), 0, 1000) : null,
        ]);
    }

    private static function labelledNote(?string $label, ?string $text): ?string
    {
        return implode(' — ', array_filter([trim((string) $label), trim((string) $text)], filled(...))) ?: null;
    }
}
