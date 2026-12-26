<?php

namespace App\Reports;

use App\Models\Equipment;
use App\Support\RowLinks;
use Illuminate\Support\Collection;
use stdClass;

class TopFailingReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'fault_type_id', 'fault_cause_id'];

    public function columns(): array
    {
        return [
            Column::link('code', __('Code'), 'url'),
            Column::text('equipment', __('Equipment')),
            Column::text('department', __('Department'), groupable: true),
            Column::text('category', __('Category'), groupable: true),
            Column::int('failures', __('FailureCount'), total: true),
            Column::int('open', __('OpenRequests'), total: true),
            Column::date('last_failure', __('LastFailure')),
            Column::hours('downtime', __('DowntimeHours')),
            Column::money('cost', __('TotalCost')),
            Column::badge('status', __('EquipmentStatus'), 'status_class'),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $sums = $this->sums($filters->requests()->where('is_preventive', false)->whereNotNull('equipment_id'), 'equipment_id');
        $equipment = Equipment::query()->with('department')->whereIntegerInRaw('id', $sums->pluck('equipment_id'))->get()->keyBy('id');
        $link = RowLinks::to('equipment.show');

        return $sums
            ->map(function (stdClass $sum) use ($equipment, $link): array {
                $machine = $equipment[$sum->equipment_id];

                return [
                    'code' => $machine->code,
                    'url' => $link($machine->id),
                    'equipment' => $machine->name,
                    'department' => $machine->department?->localized_name ?? '-',
                    'category' => $machine->category->label(),
                    'failures' => (int) $sum->requests,
                    'open' => (int) $sum->still_open,
                    'last_failure' => substr($sum->last_request, 0, 10),
                    'downtime' => round((float) $sum->completion_hours, 1),
                    'cost' => round((float) $sum->cost, 2),
                    'status' => $machine->status->label(),
                    'status_class' => $machine->status->badge(),
                ];
            })
            ->sortByDesc('failures')
            ->values();
    }
}
