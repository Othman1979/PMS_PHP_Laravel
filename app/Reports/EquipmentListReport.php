<?php

namespace App\Reports;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The equipment screen as a file: every machine its filters match. The PDF shows the visible columns, Excel all of them. */
class EquipmentListReport extends Report
{
    /**
     * @param  Builder<Equipment>  $equipment
     * @param  array<string, string>  $chosen  label => value of the filters in use
     */
    public function __construct(private readonly Builder $equipment, private readonly array $chosen) {}

    public function title(): string
    {
        return __('EquipmentRegistry');
    }

    public function describe(ReportFilters $filters): array
    {
        return [...$this->chosen, __('TotalEquipment') => number_format($this->equipment->count())];
    }

    public function columns(): array
    {
        return [
            Column::text('code', __('Code')),
            Column::text('name', __('Name')),
            Column::text('category', __('Category')),
            Column::text('department', __('Department')),
            Column::text('location', __('Location')),
            Column::text('manufacturer', __('Manufacturer')),
            Column::text('model', __('Model')),
            Column::text('serial_number', __('SerialNumber')),
            Column::badge('status', __('Status'), 'status_class'),
            Column::date('warranty_end', __('WarrantyEnd')),
            Column::date('next_maintenance', __('NextMaintenance')),
            Column::text('last_maintenance', __('LastMaintenance'), visible: false),
            Column::text('purchase_date', __('PurchaseDate'), visible: false),
            Column::text('vendor', __('Vendor'), visible: false),
            Column::money('purchase_price', __('PurchasePrice'), total: false, visible: false),
            Column::text('warranty_start', __('WarrantyStart'), visible: false),
            Column::text('warranty_provider', __('WarrantyProvider'), visible: false),
            Column::text('warranty_number', __('WarrantyNumber'), visible: false),
            Column::text('food_contact', __('FoodContact'), visible: false),
            Column::text('is_critical', __('CriticalEquipment'), visible: false),
            Column::text('ccp_reference', __('CcpReference'), visible: false),
            Column::text('last_calibration', __('LastCalibration'), visible: false),
            Column::text('next_calibration', __('NextCalibration'), visible: false),
            Column::text('notes', __('Notes'), visible: false),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $date = fn (?Carbon $date): ?string => $date?->format('Y-m-d');
        $yes = fn (bool $value): ?string => $value ? __('Yes') : null;

        return $this->equipment->get()->toBase()->map(fn (Equipment $e) => [
            ...$e->only(['code', 'name', 'location', 'manufacturer', 'model', 'serial_number', 'vendor', 'purchase_price', 'warranty_provider', 'warranty_number', 'ccp_reference', 'notes']),
            'category' => $e->category->label(),
            'department' => $e->department?->localized_name,
            'status' => $e->status->label(),
            'status_class' => $e->status->badge(),
            'warranty_start' => $date($e->warranty_start),
            'warranty_end' => $date($e->warranty_end),
            'last_maintenance' => $date($e->last_maintenance_date),
            'next_maintenance' => $date($e->next_maintenance_date),
            'purchase_date' => $date($e->purchase_date),
            'food_contact' => $yes($e->food_contact),
            'is_critical' => $yes($e->is_critical),
            'last_calibration' => $date($e->last_calibration_date),
            'next_calibration' => $date($e->next_calibration_date),
        ]);
    }
}
