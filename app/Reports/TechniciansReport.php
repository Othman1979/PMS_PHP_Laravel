<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\RequestTechnician;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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
        return $this->performance($this->requests($filters), $filters->technicianId);
    }

    /**
     * One row per technician who leads, joined or worked on any of the requests.
     *
     * @param  Collection<int, stdClass>  $requests
     * @return Collection<int, array<string, mixed>>
     */
    public function performance(Collection $requests, ?int $technicianId): Collection
    {
        $work = $this->work($requests->whereNotNull('assigned_technician_id'));

        return User::query()->whereKey(array_keys($work))
            ->when($technicianId, fn (Builder $q) => $q->whereKey($technicianId))
            ->get()->map(function (User $technician) use ($work) {
                $all = collect($work[$technician->id]);
                $completed = $all->where('completed', true);
                $lead = $completed->where('led', true)->count();

                return [
                    'technician' => $technician->full_name,
                    'specialty' => $technician->specialtyLabel() ?: '-',
                    'assigned' => $all->count(),
                    'completed' => $completed->count(),
                    'lead' => $lead,
                    'participant' => $completed->count() - $lead,
                    'open' => $all->where('open', true)->count(),
                    'completion_rate' => round($completed->count() / $all->count() * 100, 1),
                    'avg_response' => $this->avgHours($all->pluck('request'), 'started_at'),
                    'avg_completion' => $this->avgHours($completed->pluck('request'), 'completed_at'),
                    'cost' => round($all->where('assigned', true)->sum('request.cost'), 2),
                ];
            })
            ->sortByDesc('completed')
            ->values();
    }

    /**
     * What each technician did on each request; the same rules as MaintenanceRequest::technicianIds() and actualTechnicianIds().
     *
     * @param  Collection<int, stdClass>  $requests
     * @return array<int, list<array{request: stdClass, assigned: bool, completed: bool, led: bool, open: bool}>>
     */
    private function work(Collection $requests): array
    {
        $teams = RequestTechnician::query()->toBase()->whereIntegerInRaw('request_id', $requests->pluck('id'))
            ->get(['request_id', 'user_id', 'worked_at', 'worked_as_lead', 'removed_at'])->groupBy('request_id');

        $work = [];
        foreach ($requests as $request) {
            $team = $teams->get($request->id, collect())->keyBy('user_id');
            $open = ! in_array($request->status, RequestStatus::closedValues(), true);
            foreach ($team->keys()->push($request->assigned_technician_id)->unique() as $id) {
                $member = $team->get($id);
                $assigned = $id === $request->assigned_technician_id;
                $work[$id][] = [
                    'request' => $request,
                    'assigned' => $assigned,
                    'completed' => ($team->isEmpty() ? $request->completed_at : $member?->worked_at) !== null,
                    'led' => (bool) ($member->worked_as_lead ?? $assigned),
                    'open' => $open && ($assigned || $member->removed_at === null),
                ];
            }
        }

        return $work;
    }
}
