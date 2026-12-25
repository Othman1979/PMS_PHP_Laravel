<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\Equipment;
use Illuminate\Support\Collection;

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
        $requests = $this->requests($filters)->where('is_preventive', false)->whereNotNull('equipment_id')->groupBy('equipment_id');
        $equipment = Equipment::query()->with('department')->whereKey($requests->keys())->get()->keyBy('id');

        return $requests
            ->map(fn (Collection $group, int $id) => [
                'code' => $equipment[$id]->code,
                'url' => route('equipment.show', $id),
                'equipment' => $equipment[$id]->name,
                'department' => $equipment[$id]->department?->localized_name ?? '-',
                'category' => $equipment[$id]->category->label(),
                'failures' => $group->count(),
                'open' => $group->whereNotIn('status', RequestStatus::closedValues())->count(),
                'last_failure' => substr($group->max('created_at'), 0, 10),
                'downtime' => round($this->hours($group, 'completed_at')->sum(), 1),
                'cost' => round($group->sum('cost'), 2),
                'status' => $equipment[$id]->status->label(),
                'status_class' => $equipment[$id]->status->badge(),
            ])
            ->sortByDesc('failures')
            ->values();
    }
}
