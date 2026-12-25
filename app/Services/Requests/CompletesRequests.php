<?php

namespace App\Services\Requests;

use App\Enums\DepartmentConfirmation;
use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Enums\StockMovementType;
use App\Models\MaintenanceRequest;
use App\Models\RepairAction;
use App\Models\User;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait CompletesRequests
{
    /** @param  array<string, mixed>  $data  input validated with RequestRules::completion() */
    public function completeFromForm(MaintenanceRequest $request, User $by, array $data): void
    {
        $parts = [];
        foreach ($data['parts'] ?? [] as $line) {
            if (! empty($line['spare_part_id']) && ! empty($line['quantity'])) {
                $parts[(int) $line['spare_part_id']] = ($parts[(int) $line['spare_part_id']] ?? 0) + (int) $line['quantity'];
            }
        }

        $checklist = [];
        foreach ($request->plan?->checklist?->items ?? [] as $item) {
            $checklist[$item->id] = ['compliant' => (bool) ($data['check'][$item->id] ?? false), 'note' => $data['check_note'][$item->id] ?? null];
        }

        $actionId = isset($data['repair_action_id']) ? (int) $data['repair_action_id'] : null;
        $temporary = (bool) ($data['is_temporary_repair'] ?? false);

        $this->complete($request, $by,
            self::labelledNote(RepairAction::query()->find($actionId)?->localized_name, $data['resolution_notes'] ?? null) ?? '',
            $data['technician_notes'] ?? null,
            $by->isTechnician() ? 0.0 : (float) ($data['cost_labor'] ?? 0),
            $parts,
            $checklist,
            isset($data['fault_type_id']) ? (int) $data['fault_type_id'] : null,
            isset($data['fault_cause_id']) ? (int) $data['fault_cause_id'] : null,
            $temporary,
            $temporary ? Carbon::parse($data['permanent_repair_due']) : null,
            $data['worked_technician_ids'] ?? null,
            $actionId);
    }

    /**
     * @param  array<int, int>  $parts  spare_part_id => quantity
     * @param  array<int, array{compliant: bool, note: ?string}>  $checklist  checklist_item_id => result
     * @param  list<int|string>|null  $workedTechnicianIds  null means the whole team, allowed only for a team of one
     */
    public function complete(MaintenanceRequest $request, User $by, string $resolution, ?string $technicianNotes,
        float $laborCost, array $parts, array $checklist, ?int $faultTypeId = null, ?int $faultCauseId = null,
        bool $temporaryRepair = false, ?Carbon $permanentRepairDue = null, ?array $workedTechnicianIds = null, ?int $repairActionId = null): void
    {
        DB::transaction(function () use ($request, $by, $resolution, $technicianNotes, $laborCost, $parts, $checklist, $faultTypeId, $faultCauseId, $temporaryRepair, $permanentRepairDue, $workedTechnicianIds, $repairActionId) {
            $current = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
            abort_if($by->isTechnician() && ! $current->isLeadTechnician($by), 403);

            $this->creditWorkers($current, $workedTechnicianIds);
            $request->unsetRelation('teamMembers');
            $this->issueParts($request, $by, $parts);
            foreach ($checklist as $itemId => $result) {
                $request->checklistResults()->updateOrCreate(['checklist_item_id' => $itemId], ['is_compliant' => $result['compliant'], 'note' => $result['note']]);
            }

            $request->fill([
                'resolution_notes' => $resolution,
                'technician_notes' => $technicianNotes ?? $request->technician_notes,
                'fault_type_id' => $faultTypeId ?? $request->fault_type_id,
                'fault_cause_id' => $faultCauseId ?? $request->fault_cause_id,
                'repair_action_id' => $repairActionId,
                'cost_labor' => (float) $request->cost_labor + $laborCost,
                'cost_parts' => (float) $request->partsUsed()->selectRaw('coalesce(sum(quantity * unit_cost_at_use), 0) as total')->value('total'),
                'completed_at' => now(),
                'department_confirmation' => DepartmentConfirmation::Pending,
                'is_temporary_repair' => $temporaryRepair,
                'permanent_repair_due' => $temporaryRepair ? $permanentRepairDue : null,
                'released_at' => null,
                'released_by_id' => null,
                'release_checklist' => null,
                'release_notes' => null,
            ]);
            $this->updateEquipment($request, $temporaryRepair);
            $this->transition($request, RequestStatus::Completed, $by, $resolution);

            if ($temporaryRepair && $permanentRepairDue !== null) {
                $this->fileFollowUp($request, $by, $permanentRepairDue);
            }
        });
    }

    /** @param  list<int|string>|null  $workerIds */
    private function creditWorkers(MaintenanceRequest $current, ?array $workerIds): void
    {
        $team = $current->technicianIds();
        if (count($team) > 1 && $workerIds === null) {
            throw ValidationException::withMessages(['worked_technician_ids' => __('Error_ConfirmWorkers')]);
        }
        $workers = array_unique(array_map(intval(...), $workerIds ?? $team));
        if (array_diff($workers, $team) !== [] || ($team !== [] && $workers === [])) {
            throw ValidationException::withMessages(['worked_technician_ids' => __('Error_InvalidWorkers')]);
        }

        foreach ($workers as $id) {
            $member = $current->teamMembers()->firstOrNew(['user_id' => $id]);
            $member->worked_at ??= now();
            $member->worked_as_lead = $member->worked_as_lead || $id === $current->assigned_technician_id;
            $member->save();
        }
    }

    /** @param  array<int, int>  $parts */
    private function issueParts(MaintenanceRequest $request, User $by, array $parts): void
    {
        ksort($parts); // always lock in the same order, so two completions cannot wait for each other
        foreach ($parts as $partId => $quantity) {
            $part = StockLedger::lock($partId);
            if ($part === null || $quantity <= 0) {
                continue;
            }
            if ($request->equipment?->food_contact && ! $part->is_food_grade) {
                throw ValidationException::withMessages(['parts' => str_replace('{0}', $part->name, __('Error_NonFoodGradePart'))]);
            }
            if ($quantity > $part->quantity) {
                throw ValidationException::withMessages(['parts' => str_replace(['{0}', '{1}'], [$part->name, $part->quantity], __('Error_InsufficientStock'))]);
            }
            StockLedger::move($part, -$quantity, StockMovementType::Issue, $by->id, ['maintenance_request_id' => $request->id]);
            $request->partsUsed()->create(['spare_part_id' => $part->id, 'quantity' => $quantity, 'unit_cost_at_use' => $part->unit_cost]);
        }
    }

    private function updateEquipment(MaintenanceRequest $request, bool $temporaryRepair): void
    {
        $equipment = $request->equipment;
        $equipment?->fill(['last_maintenance_date' => today()]);
        if ($temporaryRepair && $equipment?->status === EquipmentStatus::Working) {
            $equipment->status = EquipmentStatus::WorkingWithIssues;
        } elseif (! $temporaryRepair && $request->follow_up_of_id !== null && $equipment?->status === EquipmentStatus::WorkingWithIssues
            && ! $equipment->requiresCommissioning() && ! $this->awaitsAnotherPermanentRepair($request)) {
            $equipment->status = EquipmentStatus::Working;
        }

        $plan = $request->is_preventive ? $request->plan : null;
        if ($plan !== null) {
            $plan->last_executed_date = today();
            if ($plan->next_due_date->lte(today())) {
                $plan->next_due_date = today()->addDays($plan->frequency_days);
            }
            $plan->save();
        }
        $equipment?->save();
    }

    private function awaitsAnotherPermanentRepair(MaintenanceRequest $request): bool
    {
        return MaintenanceRequest::query()->whereKeyNot($request->id)->where('equipment_id', $request->equipment_id)
            ->whereNotNull('follow_up_of_id')->whereNotIn('status', RequestStatus::closedValues())->exists();
    }

    /** Repairing temporarily again moves the date of the follow-up that is still open. */
    private function fileFollowUp(MaintenanceRequest $request, User $by, Carbon $due): void
    {
        $dueAt = $due->copy()->endOfDay();
        $open = $request->followUps()->whereNotIn('status', RequestStatus::closedValues())->first();
        $open?->update(['due_at' => $dueAt, 'escalated_at' => null]) ?? $this->create(
            $by,
            $request->equipment,
            $request->department_id,
            str_replace(['{0}', '{1}'], [$request->request_number, Str::limit($request->resolution_notes ?: $request->description, 300)], __('FollowUpDescription')),
            $request->priority,
            faultTypeId: $request->fault_type_id,
            foodSafetyImpact: $request->food_safety_impact,
            followUpOfId: $request->id,
            dueAt: $dueAt,
            location: $request->location,
        );
        $this->notifier->repairedTemporarily($request, $by);
    }
}
