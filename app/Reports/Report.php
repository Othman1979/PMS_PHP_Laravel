<?php

namespace App\Reports;

use App\Models\MaintenanceRequest;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
     * The matching requests as plain rows: building thousands of models, dates above all, takes seconds.
     *
     * @return Collection<int, stdClass>
     */
    protected function requests(ReportFilters $filters): Collection
    {
        return $filters->requests()->toBase()->get(['id', 'status', 'priority_id', 'department_id', 'equipment_id', 'fault_type_id', 'fault_cause_id',
            'assigned_technician_id', 'is_preventive', 'created_at', 'started_at', 'completed_at', DB::raw('cost_labor + cost_parts as cost')]);
    }

    /**
     * id => value of the records that occur in the rows, so each is worked out once and not once per row.
     *
     * @param  Builder<covariant Model>  $records
     * @param  Collection<int, int|null>  $ids
     * @param  Closure(Model): mixed  $value
     * @return array<int, mixed>
     */
    protected function lookUp(Builder $records, Collection $ids, Closure $value): array
    {
        return $records->whereKey($ids->filter()->unique()->values()->all())->get()
            ->mapWithKeys(fn (Model $record) => [$record->getKey() => $value($record)])
            ->all();
    }

    /**
     * Counts and costs per group, computed by the database, in the order the groups first appear.
     *
     * @param  Builder<MaintenanceRequest>  $requests
     * @return Collection<int, stdClass>
     */
    protected function sums(Builder $requests, string ...$groupBy): Collection
    {
        return $requests->toBase()->select($groupBy)->selectRaw('count(*) as requests, count(completed_at) as completed, sum(is_preventive) as preventive,
            sum(cost_labor) as cost_labor, sum(cost_parts) as cost_parts, sum(cost_labor + cost_parts) as cost, max(created_at) as last_request')
            ->groupBy($groupBy)->orderByRaw('min(id)')->get();
    }

    /**
     * Hours from creation to the given moment, for the requests that reached it.
     *
     * @param  Collection<int, stdClass>  $requests
     * @return Collection<int, float>
     */
    protected function hours(Collection $requests, string $until): Collection
    {
        return $requests->whereNotNull($until)->map(fn (stdClass $r) => (strtotime($r->{$until}) - strtotime($r->created_at)) / 3600);
    }

    /** @param  Collection<int, stdClass>  $requests */
    protected function avgHours(Collection $requests, string $until): ?float
    {
        $hours = $this->hours($requests, $until);

        return $hours->isEmpty() ? null : round($hours->avg(), 1);
    }

    private function name(): string
    {
        return Str::beforeLast(class_basename($this), 'Report');
    }
}
