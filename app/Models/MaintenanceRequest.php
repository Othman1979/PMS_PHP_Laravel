<?php

namespace App\Models;

use App\Enums\DepartmentConfirmation;
use App\Enums\RequestStatus;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\RemembersRelated;
use App\Models\Concerns\RequestAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'request_number', 'equipment_id', 'department_id', 'created_by_id', 'description', 'location', 'priority_id', 'fault_type_id', 'fault_cause_id', 'postpone_reason_id', 'repair_action_id', 'status',
    'assigned_technician_id', 'assigned_at', 'due_at', 'escalated_at', 'accepted_at', 'started_at', 'completed_at', 'closed_at',
    'is_under_warranty', 'is_preventive', 'preventive_maintenance_plan_id', 'cost_labor', 'cost_parts',
    'resolution_notes', 'technician_notes', 'department_confirmation',
    'food_safety_impact', 'affected_product', 'food_safety_decision', 'is_temporary_repair', 'permanent_repair_due', 'follow_up_of_id',
    'released_at', 'released_by_id', 'release_checklist', 'release_notes',
    'archived_at', 'cancelled_at', 'cancelled_by_id', 'cancel_reason',
])]
class MaintenanceRequest extends Model
{
    use Numbered, RemembersRelated, RequestAccess;

    public const ASSIGNABLE = [RequestStatus::New, RequestStatus::UnderReview, RequestStatus::Reopened];

    public const IN_HAND = [RequestStatus::Assigned, RequestStatus::Accepted, RequestStatus::InProgress, RequestStatus::WaitingParts];

    public const COMPLETABLE = [RequestStatus::InProgress, RequestStatus::WaitingParts];

    public const RELEASE_CHECKLIST = ['tools_removed', 'cleaned', 'sanitized', 'function_checked'];

    protected static function numbering(): array
    {
        return ['column' => 'request_number', 'series' => 'MR-'.now()->year.'-', 'digits' => 5];
    }

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'department_confirmation' => DepartmentConfirmation::class,
            'assigned_at' => 'datetime',
            'due_at' => 'datetime',
            'escalated_at' => 'datetime',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'closed_at' => 'datetime',
            'archived_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_under_warranty' => 'boolean',
            'is_preventive' => 'boolean',
            'food_safety_impact' => 'boolean',
            'is_temporary_repair' => 'boolean',
            'permanent_repair_due' => 'date',
            'released_at' => 'datetime',
            'release_checklist' => 'array',
            'cost_labor' => 'decimal:2',
            'cost_parts' => 'decimal:2',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(Priority::class);
    }

    public function faultType(): BelongsTo
    {
        return $this->belongsTo(FaultType::class);
    }

    public function faultCause(): BelongsTo
    {
        return $this->belongsTo(FaultCause::class);
    }

    public function postponeReason(): BelongsTo
    {
        return $this->belongsTo(PostponeReason::class);
    }

    public function repairAction(): BelongsTo
    {
        return $this->belongsTo(RepairAction::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(RequestTechnician::class, 'request_id')->orderBy('id');
    }

    /** @return Collection<int, RequestTechnician> */
    public function activeTeamMembers(): Collection
    {
        return $this->teamMembers->whereNull('removed_at');
    }

    /** @return list<int> */
    public function technicianIds(): array
    {
        return array_values(array_unique(array_filter([
            $this->assigned_technician_id,
            ...$this->activeTeamMembers()->pluck('user_id')->all(),
        ])));
    }

    /** @return list<int> */
    public function actualTechnicianIds(): array
    {
        if ($this->teamMembers->isEmpty() && $this->completed_at !== null) {
            return array_values(array_filter([$this->assigned_technician_id]));
        }

        return $this->teamMembers->whereNotNull('worked_at')->pluck('user_id')->all();
    }

    #[Scope]
    protected function assignedTo(Builder $query, int $userId): void
    {
        $query->where(fn (Builder $team) => $team
            ->where('assigned_technician_id', $userId)
            ->orWhereHas('teamMembers', fn (Builder $member) => $member->where('user_id', $userId)->whereNull('removed_at')));
    }

    #[Scope]
    protected function openTasksOf(Builder $query, User $technician): void
    {
        $query->assignedTo($technician->id)->whereIn('status', self::IN_HAND)
            ->orderByRaw('case when due_at is not null and due_at < ? then 0 else 1 end', [now()])
            ->orderByRaw(Priority::rankSql().' desc')->orderBy('due_at')->orderBy('assigned_at');
    }

    #[Scope]
    protected function lastDoneBy(Builder $query, User $technician): void
    {
        $query->assignedTo($technician->id)->whereIn('status', [RequestStatus::Completed, RequestStatus::Closed])
            ->latest('completed_at')->limit(5);
    }

    public function followUpOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follow_up_of_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(self::class, 'follow_up_of_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PreventiveMaintenancePlan::class, 'preventive_maintenance_plan_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class, 'request_id');
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(RequestTimeline::class, 'request_id');
    }

    public function partsUsed(): HasMany
    {
        return $this->hasMany(RequestPartUsed::class, 'request_id');
    }

    public function checklistResults(): HasMany
    {
        return $this->hasMany(ChecklistResult::class, 'request_id');
    }

    public function totalCost(): float
    {
        return (float) $this->cost_labor + (float) $this->cost_parts;
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, RequestStatus::closed(), true);
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null && $this->isOpen() && $this->due_at->isPast();
    }

    public function clearClosure(): static
    {
        return $this->fill([
            'completed_at' => null, 'closed_at' => null, 'archived_at' => null, 'escalated_at' => null,
            'cancelled_at' => null, 'cancelled_by_id' => null, 'cancel_reason' => null,
        ]);
    }

    public function requiresRelease(): bool
    {
        return $this->equipment !== null && $this->equipment->food_contact;
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    public function hasOpenFollowUp(): bool
    {
        return $this->followUps()->whereNotIn('status', RequestStatus::closedValues())->exists();
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNotIn('status', RequestStatus::closedValues());
    }

    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->open()->whereNotNull('due_at')->where('due_at', '<', now());
    }

    /** Food-safety faults with something left to do: still open, or repaired and waiting to be signed back into use. */
    #[Scope]
    protected function foodSafetyPending(Builder $query): void
    {
        $query->where('food_safety_impact', true)->where(fn (Builder $pending) => $pending
            ->whereNotIn('status', RequestStatus::closedValues())
            ->orWhere(fn (Builder $repaired) => $repaired->where('status', RequestStatus::Completed)->whereNull('released_at')
                ->whereHas('equipment', fn (Builder $equipment) => $equipment->where('food_contact', true))));
    }

    #[Scope]
    protected function inBranch(Builder $query, ?int $branchId): void
    {
        $query->when($branchId, fn (Builder $q) => $q->whereIn('department_id', Department::query()->withoutEagerLoads()->select('id')->where('branch_id', $branchId)));
    }

    #[Scope]
    protected function archived(Builder $query, bool $archived = true): void
    {
        $archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    #[Scope]
    protected function archivable(Builder $query, int $days): void
    {
        $cutoff = now()->subDays($days);
        $query->whereNull('archived_at')
            ->whereIn('status', RequestStatus::closedValues())
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $c) => $c->where('status', RequestStatus::Cancelled)->where('cancelled_at', '<', $cutoff))
                ->orWhere(fn (Builder $c) => $c->where('status', RequestStatus::Closed)->where('closed_at', '<', $cutoff))
                ->orWhere(fn (Builder $c) => $c->where('status', RequestStatus::Completed)->where('completed_at', '<', $cutoff))
                ->orWhere(fn (Builder $c) => $c->whereNull('cancelled_at')->whereNull('closed_at')->whereNull('completed_at')->where('updated_at', '<', $cutoff)));
    }
}
