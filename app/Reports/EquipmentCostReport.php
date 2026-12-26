<?php

namespace App\Reports;

use App\Models\Equipment;
use App\Support\RowLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

class EquipmentCostReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'equipment_id'];

    protected bool $allTime = true;

    public const WRITE_OFF_RATIO = 100.0;

    public const REVIEW_RATIO = 50.0;

    public const REVIEW_DEPARTMENT_SHARE = 40.0;

    public const VERDICT_OK = 'ok';

    public const VERDICT_REVIEW = 'review';

    public const VERDICT_WRITE_OFF = 'write_off';

    public function columns(): array
    {
        return [
            Column::link('code', __('Code'), 'url'),
            Column::text('equipment', __('Equipment')),
            Column::text('department', __('Department'), groupable: true),
            Column::text('category', __('Category'), groupable: true, visible: false),
            Column::date('purchase_date', __('PurchaseDate')),
            Column::money('purchase_price', __('PurchasePrice')),
            Column::int('requests', __('TotalRequests'), total: true),
            Column::int('failures', __('FailureCount'), total: true),
            Column::money('cost_labor', __('LaborCost')),
            Column::money('cost_parts', __('PartsCost')),
            Column::money('cost', __('MaintenanceCost')),
            Column::money('avg_cost', __('AvgCostPerRequest'), total: false),
            Column::percent('ratio', __('CostToPriceRatio')),
            Column::percent('department_share', __('ShareOfDepartmentCost')),
            Column::date('last_request', __('LastFailure')),
            Column::badge('status', __('EquipmentStatus'), 'status_class', groupable: false),
            Column::badge('verdict', __('Recommendation'), 'verdict_class'),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $sums = $this->sums($filters->requests(allEquipment: true)->whereNotNull('equipment_id'), 'equipment_id', 'department_id');
        $departmentTotals = $sums->groupBy('department_id')->map->sum('cost');
        $equipment = Equipment::query()->with('department')
            ->when($filters->equipmentId, fn (Builder $q) => $q->whereKey($filters->equipmentId))
            ->get()->keyBy('id');

        $link = RowLinks::to('equipment.show');

        return $sums->groupBy('equipment_id')->intersectByKeys($equipment)
            ->map(fn (Collection $group, int $id) => $this->row($equipment[$id], $group, (float) $departmentTotals->get($equipment[$id]->department_id), $link($id)))
            ->sortBy([['ratio', 'desc'], ['cost', 'desc']])
            ->values();
    }

    /**
     * @param  Collection<int, stdClass>  $sums  one per department that raised requests for this equipment
     * @return array<string, mixed>
     */
    private function row(Equipment $equipment, Collection $sums, float $departmentTotal, string $url): array
    {
        $requests = (int) $sums->sum('requests');
        $cost = round((float) $sums->sum('cost'), 2);
        $price = $equipment->purchase_price === null ? null : (float) $equipment->purchase_price;
        $ratio = $price > 0 ? round($cost / $price * 100, 1) : null;
        $share = $departmentTotal > 0 ? round($cost / $departmentTotal * 100, 1) : 0.0;
        $verdict = self::verdict($ratio, $share);

        return [
            'code' => $equipment->code,
            'url' => $url,
            'equipment' => $equipment->name,
            'department' => $equipment->department?->localized_name ?? '-',
            'category' => $equipment->category->label(),
            'purchase_date' => $equipment->purchase_date?->format('Y-m-d'),
            'purchase_price' => $price,
            'requests' => $requests,
            'failures' => $requests - (int) $sums->sum('preventive'),
            'cost_labor' => round((float) $sums->sum('cost_labor'), 2),
            'cost_parts' => round((float) $sums->sum('cost_parts'), 2),
            'cost' => $cost,
            'avg_cost' => round($cost / $requests, 2),
            'ratio' => $ratio,
            'department_share' => $share,
            'last_request' => substr($sums->max('last_request'), 0, 10),
            'status' => $equipment->status->label(),
            'status_class' => $equipment->status->badge(),
            'verdict' => __('Verdict_'.$verdict),
            'verdict_code' => $verdict,
            'verdict_class' => match ($verdict) {
                self::VERDICT_WRITE_OFF => 'bg-danger',
                self::VERDICT_REVIEW => 'bg-warning text-dark',
                default => 'bg-success',
            },
        ];
    }

    public static function verdict(?float $ratio, float $departmentShare): string
    {
        if ($ratio !== null && $ratio >= self::WRITE_OFF_RATIO) {
            return self::VERDICT_WRITE_OFF;
        }
        if (($ratio !== null && $ratio >= self::REVIEW_RATIO) || $departmentShare >= self::REVIEW_DEPARTMENT_SHARE) {
            return self::VERDICT_REVIEW;
        }

        return self::VERDICT_OK;
    }
}
