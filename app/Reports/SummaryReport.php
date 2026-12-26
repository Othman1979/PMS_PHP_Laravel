<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\Priority;
use Illuminate\Support\Collection;
use stdClass;

class SummaryReport extends Report
{
    /** Rows per table on the screen and in the PDF; Excel has all of them. */
    private const SHOWN_ROWS = 25;

    protected array $filters = ['from', 'to', 'department_id', 'equipment_id', 'technician_id', 'fault_type_id', 'fault_cause_id', 'state'];

    public function columns(): array
    {
        return [Column::text('label', __('Metric')), Column::text('value', __('Value'))];
    }

    public function rows(ReportFilters $filters): Collection
    {
        return collect($this->build($filters)['cards']);
    }

    /**
     * @return array{
     *     shownRows: int,
     *     cards: list<array{label: string, value: string|int|float, tone: string}>,
     *     sections: list<array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}>
     * }
     */
    public function build(ReportFilters $filters): array
    {
        $sums = $this->sums($filters->requests(), 'status', 'priority_id', 'department_id');
        $faults = $this->sums($filters->requests()->where('is_preventive', false), 'fault_type_id', 'fault_cause_id');
        $machines = $this->sums($filters->requests()->whereNotNull('equipment_id'), 'equipment_id')
            ->each(fn (stdClass $sum) => $sum->failures = $sum->requests - $sum->preventive);
        $total = $sums->sum('requests');
        $open = $sums->sum('still_open');

        $statuses = collect(RequestStatus::options());
        $priorities = Priority::remembered()->mapWithKeys(fn (Priority $p) => [$p->id => $p->label()]);
        $departments = Department::remembered()->pluck('localized_name', 'id');
        $faultTypes = FaultType::remembered()->pluck('localized_name', 'id');
        $faultCauses = FaultCause::remembered()->pluck('localized_name', 'id');
        $equipment = Equipment::with('department')->get(['id', 'name', 'department_id'])->mapWithKeys(fn (Equipment $e) => [$e->id => $e->labelWithDepartment()]);

        return [
            'shownRows' => self::SHOWN_ROWS,
            'cards' => [
                ['label' => __('TotalRequests'), 'value' => $total, 'tone' => ''],
                ['label' => __('OpenRequests'), 'value' => $open, 'tone' => 'primary'],
                ['label' => __('ClosedRequests'), 'value' => $total - $open, 'tone' => 'dark'],
                ['label' => __('AvgResponseHours'), 'value' => $this->average($sums->sum('response_hours'), $sums->sum('started')) ?? 0, 'tone' => ''],
                ['label' => __('AvgCompletionHours'), 'value' => $this->average($sums->sum('completion_hours'), $sums->sum('completed')) ?? 0, 'tone' => ''],
                ['label' => __('TotalCost'), 'value' => number_format($sums->sum('cost'), 2), 'tone' => 'success'],
            ],
            'sections' => [
                $this->counts(__('RequestsPerStatus'), $sums, 'status', $statuses),
                $this->counts(__('RequestsPerPriority'), $sums, 'priority_id', $priorities),
                $this->counts(__('RequestsPerDepartment'), $sums, 'department_id', $departments),
                $this->counts(__('RequestsPerFaultType'), $faults, 'fault_type_id', $faultTypes, __('NotSpecified')),
                $this->counts(__('RequestsPerFaultCause'), $faults, 'fault_cause_id', $faultCauses, __('NotSpecified'), 'completed'),
                $this->counts(__('TopFailingEquipment'), $machines, 'equipment_id', $equipment, count: 'failures'),
                $this->technicians($filters),
                $this->costs(__('CostPerDepartment'), $sums, 'department_id', $departments),
                $this->costs(__('CostPerEquipment'), $machines, 'equipment_id', $equipment),
            ],
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $sums
     * @param  Collection<array-key, string>  $names  value of the column => name shown
     * @return array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}
     */
    private function counts(string $title, Collection $sums, string $column, Collection $names, string $unnamed = '-', string $count = 'requests'): array
    {
        $total = $sums->sum($count);

        return [
            'title' => $title,
            'columns' => [Column::text('name', $title), Column::int('count', __('Count'), total: true), Column::percent('share', __('ShareOfTotal'))],
            'rows' => $sums->groupBy(fn (stdClass $sum) => $names->get($sum->{$column}, $unnamed))->map->sum($count)->filter()->sortDesc()->map(fn (int $count, string $name) => [
                'name' => $name,
                'count' => $count,
                'share' => round($count / $total * 100, 1),
            ])->values(),
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $sums
     * @param  Collection<array-key, string>  $names  value of the column => name shown
     * @return array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}
     */
    private function costs(string $title, Collection $sums, string $column, Collection $names): array
    {
        return [
            'title' => $title,
            'columns' => [Column::text('name', $title), Column::int('count', __('Count'), total: true), Column::money('cost', __('TotalCost'))],
            'rows' => $sums->groupBy(fn (stdClass $sum) => $names->get($sum->{$column}, '-'))->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'count' => (int) $group->sum('requests'),
                'cost' => round($group->sum('cost'), 2),
            ])->sortByDesc('cost')->values(),
        ];
    }

    /** @return array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>} */
    private function technicians(ReportFilters $filters): array
    {
        return [
            'title' => __('TechnicianPerformance'),
            'columns' => [Column::text('technician', __('Technician')), Column::int('completed', __('CompletedRequests')), Column::int('lead', __('WorkedAsLead')), Column::int('participant', __('WorkedAsParticipant')), Column::hours('avg_completion', __('AvgCompletionHours'))],
            'rows' => (new TechniciansReport)->performance($filters),
        ];
    }
}
