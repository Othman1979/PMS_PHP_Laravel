<?php

namespace App\Reports;

use App\Enums\StockMovementType;
use App\Models\Department;
use App\Models\StockMovement;
use App\Support\RowLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use stdClass;

class StockReport extends LongReport
{
    protected array $filters = ['from', 'to', 'spare_part_id', 'movement_type', 'department_id', 'equipment_id'];

    protected ?string $group = 'type';

    public function columns(): array
    {
        return [
            Column::date('date', __('Date')),
            Column::text('part', __('SparePart'), groupable: true),
            Column::text('part_number', __('PartNumber'), visible: false),
            Column::badge('type', __('MovementType'), 'type_class'),
            Column::int('quantity', __('Quantity'), total: true),
            Column::money('unit_cost', __('UnitCost'), total: false),
            Column::money('value', __('Value')),
            Column::int('balance_after', __('BalanceAfter')),
            Column::link('request_number', __('RequestNumber'), 'request_url'),
            Column::text('equipment', __('Equipment'), groupable: true),
            Column::text('department', __('Department'), groupable: true),
            Column::text('receipt', __('GoodsReceipt'), visible: false),
            Column::text('user', __('User'), groupable: true, visible: false),
            Column::text('note', __('Note'), visible: false),
        ];
    }

    protected function records(ReportFilters $filters): QueryBuilder
    {
        return StockMovement::query()
            ->when($filters->from, fn (Builder $q) => $q->where('date', '>=', $filters->from->startOfDay()))
            ->when($filters->to, fn (Builder $q) => $q->where('date', '<=', $filters->to->endOfDay()))
            ->when($filters->sparePartId, fn (Builder $q) => $q->where('spare_part_id', $filters->sparePartId))
            ->when($filters->movementType, fn (Builder $q) => $q->where('type', $filters->movementType))
            ->when($filters->branchId, fn (Builder $q) => $q->whereHas('maintenanceRequest', fn (Builder $r) => $r->inBranch($filters->branchId)))
            ->when($filters->departmentId, fn (Builder $q) => $q->whereHas('maintenanceRequest', fn (Builder $r) => $r->where('department_id', $filters->departmentId)))
            ->when($filters->equipmentId, fn (Builder $q) => $q->whereHas('maintenanceRequest', fn (Builder $r) => $r->where('equipment_id', $filters->equipmentId)))
            ->detailed()
            ->toBase();
    }

    protected function present(Collection $movements): Collection
    {
        $departments = Department::remembered()->pluck('localized_name', 'id');
        $types = [];
        foreach (StockMovementType::cases() as $type) {
            $types[$type->value] = ['label' => $type->label(), 'class' => $type->badge()];
        }
        $link = RowLinks::to('requests.show');

        return $movements->map(fn (stdClass $m) => [
            'date' => substr($m->date, 0, 10),
            'part' => $m->part ?? '-',
            'part_number' => $m->part_number ?? '-',
            'type' => $types[$m->type]['label'],
            'type_class' => $types[$m->type]['class'],
            'quantity' => (int) $m->quantity,
            'unit_cost' => (float) $m->unit_cost,
            'value' => round(abs((int) $m->quantity) * (float) $m->unit_cost, 2),
            'balance_after' => (int) $m->balance_after,
            'request_number' => $m->request_number,
            'request_url' => $m->maintenance_request_id ? $link($m->maintenance_request_id) : null,
            'equipment' => $m->equipment === null ? '-' : $m->equipment.' · '.$departments[$m->equipment_department_id],
            'department' => $departments[$m->department_id] ?? '-',
            'receipt' => $m->receipt ?? '-',
            'user' => $m->user ?? '-',
            'note' => $m->note ?? '',
        ]);
    }
}
