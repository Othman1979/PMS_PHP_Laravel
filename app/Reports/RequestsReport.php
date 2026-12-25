<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Models\RequestTechnician;
use App\Models\User;
use App\Support\RowLinks;
use Illuminate\Support\Collection;
use stdClass;

class RequestsReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'equipment_id', 'technician_id', 'fault_type_id', 'fault_cause_id', 'state'];

    public function columns(): array
    {
        return [
            Column::link('request_number', __('RequestNumber'), 'url'),
            Column::text('description', __('Description'), width: 260),
            Column::text('equipment', __('Equipment'), groupable: true),
            Column::text('location', __('FaultLocation')),
            Column::text('department', __('Department'), groupable: true),
            Column::text('created_by', __('CreatedBy'), groupable: true, visible: false),
            Column::text('technician', __('LeadTechnician'), groupable: true),
            Column::text('workers', __('ActualParticipants'), width: 280),
            Column::badge('priority', __('Priority'), 'priority_color'),
            Column::text('fault_type', __('FaultType'), groupable: true),
            Column::text('fault_cause', __('FaultCause'), groupable: true),
            Column::text('repair_action', __('RepairAction'), groupable: true),
            Column::text('postpone_reason', __('PostponeReason'), groupable: true, visible: false),
            Column::badge('status', __('Status'), 'status_class'),
            Column::date('created_at', __('CreatedAt')),
            Column::date('completed_at', __('CompletedAt')),
            Column::hours('hours', __('CompletionHours')),
            Column::money('cost_labor', __('LaborCost')),
            Column::money('cost_parts', __('PartsCost')),
            Column::money('cost', __('Cost')),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $requests = $filters->requests()->toBase()->latest()->get(['id', 'request_number', 'description', 'location', 'department_id', 'equipment_id',
            'created_by_id', 'assigned_technician_id', 'priority_id', 'fault_type_id', 'fault_cause_id', 'repair_action_id', 'postpone_reason_id',
            'status', 'created_at', 'completed_at', 'cost_labor', 'cost_parts']);
        $teams = RequestTechnician::query()->toBase()->whereIntegerInRaw('request_id', $requests->pluck('id'))->orderBy('id')
            ->get(['request_id', 'user_id', 'worked_at', 'worked_as_lead'])->groupBy('request_id');

        $departments = $this->lookUp(Department::query(), $requests->pluck('department_id'), fn (Department $d) => $d->localized_name);
        $equipment = $this->lookUp(Equipment::query()->with('department'), $requests->pluck('equipment_id'),
            fn (Equipment $e) => ['label' => $e->labelWithDepartment(), 'location' => $e->location]);
        $userIds = $requests->pluck('created_by_id')->merge($requests->pluck('assigned_technician_id'))->merge($teams->flatten(1)->pluck('user_id'));
        $users = $this->lookUp(User::query(), $userIds, function (User $user) {
            $specialty = $user->specialtyLabel();
            $suffix = ($specialty ? ' — '.$specialty : '').')';

            return [
                'name' => $user->full_name,
                'lead' => $user->full_name.' ('.__('LeadTechnician').$suffix,
                'participant' => $user->full_name.' ('.__('Participant').$suffix,
            ];
        });
        $priorities = $this->lookUp(Priority::query(), $requests->pluck('priority_id'), fn (Priority $p) => ['label' => $p->label(), 'color' => $p->color]);
        $faultTypes = $this->lookUp(FaultType::query(), $requests->pluck('fault_type_id'), fn (FaultType $t) => $t->localized_name);
        $faultCauses = $this->lookUp(FaultCause::query(), $requests->pluck('fault_cause_id'), fn (FaultCause $c) => $c->localized_name);
        $repairActions = $this->lookUp(RepairAction::query(), $requests->pluck('repair_action_id'), fn (RepairAction $a) => $a->localized_name);
        $postponeReasons = $this->lookUp(PostponeReason::query(), $requests->pluck('postpone_reason_id'), fn (PostponeReason $r) => $r->localized_name);

        $statuses = [];
        foreach (RequestStatus::cases() as $status) {
            $statuses[$status->value] = ['label' => $status->label(), 'class' => $status->badge()];
        }
        $generalFault = __('GeneralFault');
        $link = RowLinks::to('requests.show');

        return $requests
            ->map(function (stdClass $r) use ($teams, $departments, $equipment, $users, $priorities, $faultTypes, $faultCauses, $repairActions, $postponeReasons, $statuses, $generalFault, $link) {
                $team = $teams->get($r->id);

                return [
                    'request_number' => $r->request_number,
                    'url' => $link($r->id),
                    'description' => $r->description,
                    'equipment' => $equipment[$r->equipment_id]['label'] ?? $generalFault,
                    'location' => $equipment[$r->equipment_id]['location'] ?? $r->location ?? '-',
                    'department' => $departments[$r->department_id] ?? '-',
                    'created_by' => $users[$r->created_by_id]['name'] ?? '-',
                    'technician' => $users[$r->assigned_technician_id]['name'] ?? '-',
                    'workers' => $team?->whereNotNull('worked_at')
                        ->map(fn (stdClass $member) => $users[$member->user_id][$member->worked_as_lead ? 'lead' : 'participant'])->implode(' / ')
                        ?: ($team === null && $r->completed_at ? $users[$r->assigned_technician_id]['name'] ?? null : '-'),
                    'priority' => $priorities[$r->priority_id]['label'],
                    'priority_color' => $priorities[$r->priority_id]['color'],
                    'fault_type' => $faultTypes[$r->fault_type_id] ?? '-',
                    'fault_cause' => $faultCauses[$r->fault_cause_id] ?? '-',
                    'repair_action' => $repairActions[$r->repair_action_id] ?? '-',
                    'postpone_reason' => $postponeReasons[$r->postpone_reason_id] ?? '-',
                    'status' => $statuses[$r->status]['label'],
                    'status_class' => $statuses[$r->status]['class'],
                    'created_at' => substr($r->created_at, 0, 10),
                    'completed_at' => $r->completed_at ? substr($r->completed_at, 0, 10) : null,
                    'hours' => $r->completed_at ? round((strtotime($r->completed_at) - strtotime($r->created_at)) / 60 / 60, 1) : null,
                    'cost_labor' => (float) $r->cost_labor,
                    'cost_parts' => (float) $r->cost_parts,
                    'cost' => (float) $r->cost_labor + (float) $r->cost_parts,
                ];
            })
            ->values();
    }
}
