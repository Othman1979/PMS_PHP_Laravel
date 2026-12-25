<?php

namespace App\Reports;

use App\Models\FaultCause;
use App\Models\FaultType;
use Illuminate\Support\Collection;
use stdClass;

class FaultsReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'equipment_id', 'technician_id', 'fault_type_id', 'fault_cause_id', 'state'];

    protected ?string $group = 'fault_type';

    public function columns(): array
    {
        return [
            Column::text('fault_type', __('FaultType'), groupable: true),
            Column::text('fault_cause', __('FaultCause'), groupable: true),
            Column::int('requests', __('TotalRequests'), total: true),
            Column::int('completed', __('CompletedRequests'), total: true),
            Column::int('equipment_count', __('AffectedEquipment')),
            Column::hours('avg_completion', __('AvgCompletionHours')),
            Column::money('cost', __('TotalCost')),
            Column::percent('share', __('ShareOfTotal')),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $requests = $this->requests($filters)->where('is_preventive', false);
        $types = FaultType::remembered()->pluck('localized_name', 'id');
        $causes = FaultCause::remembered()->pluck('localized_name', 'id');

        return $requests
            ->groupBy(fn (stdClass $r) => $r->fault_type_id.'|'.$r->fault_cause_id)
            ->map(fn (Collection $group) => [
                'fault_type' => $types->get($group[0]->fault_type_id, __('NotSpecified')),
                'fault_cause' => $causes->get($group[0]->fault_cause_id, __('NotSpecified')),
                'requests' => $group->count(),
                'completed' => $group->whereNotNull('completed_at')->count(),
                'equipment_count' => $group->pluck('equipment_id')->filter()->unique()->count(),
                'avg_completion' => $this->avgHours($group, 'completed_at'),
                'cost' => round($group->sum('cost'), 2),
                'share' => round($group->count() / $requests->count() * 100, 1),
            ])
            ->sortByDesc('requests')
            ->values();
    }
}
