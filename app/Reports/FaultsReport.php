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
        $sums = $this->sums($filters->requests()->where('is_preventive', false), 'fault_type_id', 'fault_cause_id');
        $total = $sums->sum('requests');
        $types = FaultType::remembered()->pluck('localized_name', 'id');
        $causes = FaultCause::remembered()->pluck('localized_name', 'id');

        return $sums
            ->map(fn (stdClass $sum) => [
                'fault_type' => $types->get($sum->fault_type_id, __('NotSpecified')),
                'fault_cause' => $causes->get($sum->fault_cause_id, __('NotSpecified')),
                'requests' => (int) $sum->requests,
                'completed' => (int) $sum->completed,
                'equipment_count' => (int) $sum->machines,
                'avg_completion' => $this->average($sum->completion_hours, $sum->completed),
                'cost' => round((float) $sum->cost, 2),
                'share' => round($sum->requests / $total * 100, 1),
            ])
            ->sortByDesc('requests')
            ->values();
    }
}
