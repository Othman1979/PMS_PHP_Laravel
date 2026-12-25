<?php

namespace App\Reports;

use App\Models\Department;
use Illuminate\Support\Collection;
use stdClass;

class CostsReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'technician_id', 'fault_type_id', 'state'];

    public function columns(): array
    {
        return [
            Column::text('department', __('Department')),
            Column::int('requests', __('TotalRequests'), total: true),
            Column::int('completed', __('CompletedRequests'), total: true),
            Column::int('preventive', __('PreventiveRequests'), total: true),
            Column::money('cost_labor', __('LaborCost')),
            Column::money('cost_parts', __('PartsCost')),
            Column::money('cost', __('TotalCost')),
            Column::money('avg_cost', __('AvgCostPerRequest'), total: false),
            Column::percent('share', __('ShareOfTotal')),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $departments = Department::remembered()->keyBy('id');
        $sums = $this->sums($filters->requests(), 'department_id');
        $total = $sums->sum('cost');

        return $sums->map(fn (stdClass $sum) => [
            'department' => $departments->get($sum->department_id)?->localized_name ?? '-',
            'requests' => (int) $sum->requests,
            'completed' => (int) $sum->completed,
            'preventive' => (int) $sum->preventive,
            'cost_labor' => round((float) $sum->cost_labor, 2),
            'cost_parts' => round((float) $sum->cost_parts, 2),
            'cost' => round((float) $sum->cost, 2),
            'avg_cost' => round($sum->cost / $sum->requests, 2),
            'share' => $total > 0 ? round($sum->cost / $total * 100, 1) : 0,
        ])->sortByDesc('cost')->values();
    }
}
