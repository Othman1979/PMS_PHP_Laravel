<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class TechniciansReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'technician_id', 'fault_type_id', 'state'];

    public function columns(): array
    {
        return [
            Column::text('technician', __('Technician')),
            Column::text('specialty', __('Specialty'), groupable: true),
            Column::int('assigned', __('AssignedRequests')),
            Column::int('completed', __('CompletedRequests')),
            Column::int('lead', __('WorkedAsLead')),
            Column::int('participant', __('WorkedAsParticipant')),
            Column::int('open', __('OpenRequests')),
            Column::percent('completion_rate', __('CompletionRate')),
            Column::hours('avg_response', __('AvgResponseHours')),
            Column::hours('avg_completion', __('AvgCompletionHours')),
            Column::money('cost', __('CostManagedAsLead')),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        return $this->performance($filters);
    }

    /**
     * One row per technician who leads, joined or worked on any of the requests.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function performance(ReportFilters $filters): Collection
    {
        $work = $this->work($filters);

        return User::query()->whereKey($work->keys())
            ->when($filters->technicianId, fn (Builder $q) => $q->whereKey($filters->technicianId))
            ->get()->map(function (User $technician) use ($work) {
                $sum = $work[$technician->id];

                return [
                    'technician' => $technician->full_name,
                    'specialty' => $technician->specialtyLabel() ?: '-',
                    'assigned' => (int) $sum->assigned,
                    'completed' => (int) $sum->completed,
                    'lead' => (int) $sum->as_lead,
                    'participant' => $sum->completed - $sum->as_lead,
                    'open' => (int) $sum->still_open,
                    'completion_rate' => round($sum->completed / $sum->assigned * 100, 1),
                    'avg_response' => $sum->response_hours === null ? null : round((float) $sum->response_hours, 1),
                    'avg_completion' => $sum->completion_hours === null ? null : round((float) $sum->completion_hours, 1),
                    'cost' => round((float) $sum->cost, 2),
                ];
            })
            ->sortByDesc('completed')
            ->values();
    }

    /**
     * What each technician did on the requests; the same rules as MaintenanceRequest::technicianIds() and actualTechnicianIds().
     *
     * @return Collection<int, stdClass> by the technician's id
     */
    private function work(ReportFilters $filters): Collection
    {
        $requests = fn (): QueryBuilder => DB::query()->fromSub($filters->requests()->whereNotNull('assigned_technician_id')
            ->select(['id', 'status', 'assigned_technician_id as lead_id', 'created_at', 'started_at', 'completed_at', DB::raw('cost_labor + cost_parts as cost')]), 'r');
        $member = fn (QueryBuilder $team) => $team->from('request_technicians as t')->whereColumn('t.request_id', 'r.id');
        $times = 'r.status, r.created_at, r.started_at, r.completed_at, r.cost';

        $inTeam = $requests()->join('request_technicians as m', 'm.request_id', '=', 'r.id')
            ->selectRaw("m.user_id, case when m.user_id = r.lead_id then 1 else 0 end as is_assigned, m.worked_at as done_at, m.worked_as_lead as led, m.removed_at, {$times}");
        $leadOutsideTeam = $requests()->whereNotExists(fn (QueryBuilder $team) => $member($team)->whereColumn('t.user_id', 'r.lead_id'))
            ->selectRaw("r.lead_id, 1, case when exists (select 1 from request_technicians as t where t.request_id = r.id) then null else r.completed_at end, 1, null, {$times}");

        return DB::query()->fromSub($inTeam->unionAll($leadOutsideTeam), 'work')->groupBy('user_id')
            ->selectRaw('user_id, count(*) as assigned, count(done_at) as completed, sum(case when done_at is not null then led else 0 end) as as_lead,
                sum(case when status not in (?, ?, ?) and (is_assigned = 1 or removed_at is null) then 1 else 0 end) as still_open,
                avg('.$this->hours('started_at').') as response_hours, avg(case when done_at is not null then '.$this->hours('completed_at').' end) as completion_hours,
                sum(case when is_assigned = 1 then cost else 0 end) as cost', RequestStatus::closedValues())
            ->get()->keyBy('user_id');
    }
}
