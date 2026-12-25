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
     *     cards: list<array{label: string, value: string|int|float, tone: string}>,
     *     sections: list<array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}>
     * }
     */
    public function build(ReportFilters $filters): array
    {
        $requests = $this->requests($filters);
        $corrective = $requests->where('is_preventive', false);
        $onEquipment = $requests->whereNotNull('equipment_id');
        $open = $requests->whereNotIn('status', RequestStatus::closedValues())->count();

        $statuses = collect(RequestStatus::options());
        $priorities = Priority::remembered()->mapWithKeys(fn (Priority $p) => [$p->id => $p->label()]);
        $departments = Department::remembered()->pluck('localized_name', 'id');
        $faultTypes = FaultType::remembered()->pluck('localized_name', 'id');
        $faultCauses = FaultCause::remembered()->pluck('localized_name', 'id');
        $equipment = Equipment::with('department')->get()->mapWithKeys(fn (Equipment $e) => [$e->id => $e->labelWithDepartment()]);

        return [
            'cards' => [
                ['label' => __('TotalRequests'), 'value' => $requests->count(), 'tone' => ''],
                ['label' => __('OpenRequests'), 'value' => $open, 'tone' => 'primary'],
                ['label' => __('ClosedRequests'), 'value' => $requests->count() - $open, 'tone' => 'dark'],
                ['label' => __('AvgResponseHours'), 'value' => $this->avgHours($requests, 'started_at') ?? 0, 'tone' => ''],
                ['label' => __('AvgCompletionHours'), 'value' => $this->avgHours($requests, 'completed_at') ?? 0, 'tone' => ''],
                ['label' => __('TotalCost'), 'value' => number_format($requests->sum('cost'), 2), 'tone' => 'success'],
            ],
            'sections' => [
                $this->counts(__('RequestsPerStatus'), $requests, 'status', $statuses),
                $this->counts(__('RequestsPerPriority'), $requests, 'priority_id', $priorities),
                $this->counts(__('RequestsPerDepartment'), $requests, 'department_id', $departments),
                $this->counts(__('RequestsPerFaultType'), $corrective, 'fault_type_id', $faultTypes, __('NotSpecified')),
                $this->counts(__('RequestsPerFaultCause'), $corrective->whereNotNull('completed_at'), 'fault_cause_id', $faultCauses, __('NotSpecified')),
                $this->counts(__('TopFailingEquipment'), $onEquipment->where('is_preventive', false), 'equipment_id', $equipment),
                $this->technicians($requests, $filters->technicianId),
                $this->costs(__('CostPerDepartment'), $requests, 'department_id', $departments),
                $this->costs(__('CostPerEquipment'), $onEquipment, 'equipment_id', $equipment),
            ],
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $requests
     * @param  Collection<array-key, string>  $names  value of the column => name shown
     * @return array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}
     */
    private function counts(string $title, Collection $requests, string $column, Collection $names, string $unnamed = '-'): array
    {
        return [
            'title' => $title,
            'columns' => [Column::text('name', $title), Column::int('count', __('Count'), total: true), Column::percent('share', __('ShareOfTotal'))],
            'rows' => $requests->countBy(fn (stdClass $r) => $names->get($r->{$column}, $unnamed))->sortDesc()->map(fn (int $count, string $name) => [
                'name' => $name,
                'count' => $count,
                'share' => round($count / $requests->count() * 100, 1),
            ])->values(),
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $requests
     * @param  Collection<array-key, string>  $names  value of the column => name shown
     * @return array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}
     */
    private function costs(string $title, Collection $requests, string $column, Collection $names): array
    {
        return [
            'title' => $title,
            'columns' => [Column::text('name', $title), Column::int('count', __('Count'), total: true), Column::money('cost', __('TotalCost'))],
            'rows' => $requests->groupBy(fn (stdClass $r) => $names->get($r->{$column}, '-'))->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'count' => $group->count(),
                'cost' => round($group->sum('cost'), 2),
            ])->sortByDesc('cost')->values(),
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $requests
     * @return array{title: string, columns: list<Column>, rows: Collection<int, array<string, mixed>>}
     */
    private function technicians(Collection $requests, ?int $technicianId): array
    {
        return [
            'title' => __('TechnicianPerformance'),
            'columns' => [Column::text('technician', __('Technician')), Column::int('completed', __('CompletedRequests')), Column::int('lead', __('WorkedAsLead')), Column::int('participant', __('WorkedAsParticipant')), Column::hours('avg_completion', __('AvgCompletionHours'))],
            'rows' => (new TechniciansReport)->performance($requests, $technicianId),
        ];
    }
}
