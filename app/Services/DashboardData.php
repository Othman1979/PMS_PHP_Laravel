<?php

namespace App\Services;

use App\Enums\CalibrationStatus;
use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenancePlan;
use App\Models\Priority;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardData
{
    private const ROW_RELATIONS = ['equipment', 'department', 'assignedTechnician', 'priority'];

    public function __construct(private User $user, private ?int $branchId) {}

    /**
     * View data of the sections; the ones switched off are not read from the database.
     *
     * @param  list<string>  $widgets
     * @return array<string, mixed>
     */
    public function sections(array $widgets): array
    {
        $list = fn (string $widget, Closure $load): Collection => in_array($widget, $widgets, true) ? $load() : collect();
        $charts = array_filter($widgets, fn (string $widget) => str_starts_with($widget, 'chart_'));

        return [
            'stats' => $this->counters(),
            'openCards' => $list('today_cards', fn () => $this->requests()->with([...self::ROW_RELATIONS, 'createdBy'])
                ->whereNotIn('status', RequestStatus::closedValues())
                ->orderByRaw(Priority::rankSql().' desc')->latest()->latest('id')->take(60)->get()),
            'recent' => $list('recent', fn () => $this->requests()->with(self::ROW_RELATIONS)->latest()->latest('id')->take(8)->get()),
            'critical' => $list('critical', fn () => $this->requests()
                ->whereHas('priority', fn (Builder $priority) => $priority->where('is_critical', true))
                ->whereNotIn('status', [RequestStatus::Closed, RequestStatus::Cancelled])
                ->latest()->take(5)->get()),
            'technicianLoad' => $list('technicians', $this->technicianLoad(...)),
            'warrantyExpiring' => $list('warranty', fn () => Equipment::query()->inBranch($this->branchId)->where('has_warranty', true)
                ->whereBetween('warranty_end', [today(), today()->addDays(60)])->orderBy('warranty_end')->get()),
            'pmDueSoon' => $list('pm', fn () => PreventiveMaintenancePlan::with('equipment')->where('is_active', true)
                ->when($this->branchId, fn (Builder $query) => $query->whereHas('equipment', fn (Builder $equipment) => $equipment->inBranch($this->branchId)))
                ->where('next_due_date', '<=', today()->addDays(14))->orderBy('next_due_date')->take(10)->get()),
            'foodSafety' => in_array('food_safety', $widgets, true) && ($this->user->canManage() || $this->user->canApproveFoodSafety()) ? $this->foodSafety() : null,
            'charts' => $charts === [] ? null : $this->charts($charts),
        ];
    }

    /** @return array<string, int|Collection<string, int>> */
    public function counters(): array
    {
        $rows = $this->requests()->toBase()->groupBy('status')
            ->selectRaw('status, count(*) as total, sum(case when created_at >= ? then 1 else 0 end) as created_today, sum(case when completed_at >= ? then 1 else 0 end) as completed_today', [today(), today()])
            ->get()->keyBy('status');
        $byStatus = collect(RequestStatus::cases())->mapWithKeys(fn (RequestStatus $status) => [$status->value => (int) ($rows[$status->value]->total ?? 0)]);
        $equipment = Equipment::query()->inBranch($this->branchId)->toBase()
            ->selectRaw('count(*) as total, sum(case when status = ? then 1 else 0 end) as down', [EquipmentStatus::Down->value])->first();

        return [
            'open' => $byStatus->except([RequestStatus::InProgress->value, RequestStatus::WaitingParts->value, ...RequestStatus::closedValues()])->sum(),
            'inProgress' => $byStatus[RequestStatus::InProgress->value],
            'waitingParts' => $byStatus[RequestStatus::WaitingParts->value],
            'requestsToday' => (int) $rows->sum('created_today'),
            'completedToday' => (int) $rows->sum('completed_today'),
            'totalEquipment' => (int) $equipment->total,
            'downEquipment' => (int) $equipment->down,
            'byStatus' => $byStatus,
        ];
    }

    /** @return Builder<MaintenanceRequest> */
    public function requests(): Builder
    {
        return MaintenanceRequest::query()->visibleTo($this->user)->inBranch($this->branchId);
    }

    /** @return Collection<int, array{name: string, waiting: int, inProgress: int, postponed: int, total: int}> open requests per lead technician */
    private function technicianLoad(): Collection
    {
        $rows = $this->requests()->toBase()->whereNotNull('assigned_technician_id')->whereNotIn('status', RequestStatus::closedValues())
            ->selectRaw('assigned_technician_id, status, count(*) as total')->groupBy('assigned_technician_id', 'status')->get()
            ->groupBy('assigned_technician_id');
        $names = User::query()->whereKey($rows->keys())->pluck('full_name', 'id');

        return $rows->map(function (Collection $statuses, int $id) use ($names): array {
            $counts = $statuses->pluck('total', 'status');
            $inProgress = (int) $counts->get(RequestStatus::InProgress->value);
            $postponed = (int) $counts->get(RequestStatus::WaitingParts->value);

            return [
                'name' => $names[$id] ?? '-',
                'waiting' => (int) $counts->only([RequestStatus::Assigned->value, RequestStatus::Accepted->value, RequestStatus::Reopened->value])->sum(),
                'inProgress' => $inProgress,
                'postponed' => $postponed,
                'total' => (int) $counts->sum(),
            ];
        })->sortByDesc('total')->values();
    }

    /** @return array<string, int> what a HACCP review would ask about */
    private function foodSafety(): array
    {
        $requests = fn () => MaintenanceRequest::query()->inBranch($this->branchId);
        $calibration = Equipment::query()->inBranch($this->branchId)->inService()->measuringDevices()->get()->countBy(fn (Equipment $device) => $device->calibrationStatus()->value);

        return [
            'openFaults' => $requests()->where('food_safety_impact', true)->whereNotIn('status', RequestStatus::closedValues())->count(),
            'awaitingRelease' => $requests()->where('status', RequestStatus::Completed)->whereNull('released_at')
                ->whereHas('equipment', fn (Builder $equipment) => $equipment->where('food_contact', true))->count(),
            'calibrationExpired' => $calibration->get(CalibrationStatus::Expired->value, 0),
            'calibrationDueSoon' => $calibration->only([CalibrationStatus::DueSoon->value, CalibrationStatus::Missing->value])->sum(),
            'awaitingCommissioning' => Equipment::query()->inBranch($this->branchId)->foodSafetyRelevant()->whereNull('commissioned_at')->count(),
            'permanentRepairOverdue' => $requests()->whereNotNull('follow_up_of_id')->overdue()->count(),
        ];
    }

    /**
     * @param  array<int, string>  $charts
     * @return array<string, mixed>
     */
    private function charts(array $charts): array
    {
        $open = fn () => $this->requests()->whereNotIn('status', RequestStatus::closedValues());
        $load = fn (string $chart, Closure $build): ?array => in_array($chart, $charts, true) ? $build() : null;

        return [
            'trend' => $load('chart_trend', $this->trend(...)),
            'departments' => $load('chart_department', function () use ($open): array {
                $departments = $open()->with('department')->selectRaw('department_id, count(*) as total')->groupBy('department_id')->get();

                return [
                    'labels' => $departments->map(fn (MaintenanceRequest $row) => $row->department?->localized_name ?? '-')->all(),
                    'values' => $departments->pluck('total')->all(),
                ];
            }),
            'aging' => $load('chart_aging', function () use ($open): array {
                $labels = ['<1d', '1-3d', '3-7d', '>7d'];
                $ages = $open()->pluck('created_at')->countBy(function (Carbon $createdAt) use ($labels): string {
                    $days = $createdAt->diffInDays(now());

                    return $labels[(int) ($days >= 1) + (int) ($days >= 3) + (int) ($days >= 7)];
                });

                return ['labels' => $labels, 'values' => array_map(fn (string $label) => $ages->get($label, 0), $labels)];
            }),
            'status' => [
                'labels' => array_map(fn (RequestStatus $status) => $status->label(), RequestStatus::cases()),
                'keys' => array_column(RequestStatus::cases(), 'value'),
            ],
        ];
    }

    /** @return array{labels: list<string>, created: list<int>, completed: list<int>} the last 30 days */
    private function trend(): array
    {
        $start = today()->subDays(29);
        $days = array_map(fn (int $offset) => $start->copy()->addDays($offset)->toDateString(), range(0, 29));
        $perDay = function (string $column) use ($start, $days): array {
            $counts = $this->requests()->toBase()->where($column, '>=', $start)
                ->selectRaw("DATE({$column}) as day, count(*) as total")->groupBy('day')->pluck('total', 'day');

            return array_map(fn (string $day) => (int) ($counts[$day] ?? 0), $days);
        };

        return [
            'labels' => array_map(fn (string $day) => substr($day, 5), $days),
            'created' => $perDay('created_at'),
            'completed' => $perDay('completed_at'),
        ];
    }
}
