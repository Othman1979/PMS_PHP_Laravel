<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\MaintenanceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

abstract class Report
{
    /** @var list<string> query keys of the filters this report uses */
    protected array $filters = [];

    protected bool $allTime = false;

    protected ?string $group = null;

    /** @return list<Column> */
    abstract public function columns(): array;

    /** @return Collection<int, array<string, mixed>> */
    abstract public function rows(ReportFilters $filters): Collection;

    /** How many rows the report has, when the screen shows only the first of them. */
    public function count(ReportFilters $filters, Collection $shown): int
    {
        return $shown->count();
    }

    /** @return iterable<int, Collection<int, array<string, mixed>>> every row, in portions */
    public function portions(ReportFilters $filters): iterable
    {
        yield $this->rows($filters);
    }

    /** @return array<string, string> label => value of what was chosen, for export headers */
    public function describe(ReportFilters $filters): array
    {
        return $filters->describe();
    }

    public function key(): string
    {
        return Str::kebab($this->name());
    }

    public function title(): string
    {
        return __('Report_'.$this->name());
    }

    public function fileName(string $extension): string
    {
        return $this->key().'-'.now()->format('Ymd-Hi').'.'.$extension;
    }

    /** @return list<string> */
    public function filterKeys(): array
    {
        return $this->filters;
    }

    public function defaultFrom(): ?CarbonImmutable
    {
        return $this->allTime ? null : CarbonImmutable::today()->subMonth();
    }

    public function defaultGroup(): ?string
    {
        return $this->group;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  list<Column>|null  $columns
     * @return array<string, float|int>
     */
    public function totals(Collection $rows, ?array $columns = null): array
    {
        $totals = [];
        foreach ($columns ?? $this->columns() as $column) {
            if ($column->total) {
                $sum = $rows->sum($column->key);
                $totals[$column->key] = $column->type === 'int' ? (int) $sum : round((float) $sum, 2);
            }
        }

        return $totals;
    }

    /**
     * Counts, hours and costs per group, computed by the database, in the order the groups first appear.
     *
     * @param  Builder<MaintenanceRequest>  $requests
     * @return Collection<int, stdClass>
     */
    protected function sums(Builder $requests, string ...$groupBy): Collection
    {
        return $requests->toBase()->select($groupBy)->selectRaw('count(*) as requests, count(started_at) as started, count(completed_at) as completed,
            sum(is_preventive) as preventive, sum(case when status in (?, ?, ?) then 0 else 1 end) as still_open, count(distinct equipment_id) as machines,
            sum('.$this->hours('started_at').') as response_hours, sum('.$this->hours('completed_at').') as completion_hours,
            sum(cost_labor) as cost_labor, sum(cost_parts) as cost_parts, sum(cost_labor + cost_parts) as cost, max(created_at) as last_request', RequestStatus::closedValues())
            ->groupBy($groupBy)->orderByRaw('min(id)')->get();
    }

    /** SQL for the hours from creation to the given moment; null for a request that has not reached it. */
    protected function hours(string $until): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "(julianday({$until}) - julianday(created_at)) * 24"
            : "timestampdiff(second, created_at, {$until}) / 3600e0";
    }

    protected function average(mixed $sum, mixed $count): ?float
    {
        return $count > 0 ? round($sum / $count, 1) : null;
    }

    private function name(): string
    {
        return Str::beforeLast(class_basename($this), 'Report');
    }
}
