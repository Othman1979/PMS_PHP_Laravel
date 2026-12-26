<?php

namespace App\Reports;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use stdClass;

/** A report with one row per record: the screen shows the newest ones, Excel gets all of them in portions. */
abstract class LongReport extends Report
{
    public const SCREEN_ROWS = 3000;

    /** Laying out a PDF takes far longer than writing Excel, and nobody reads hundreds of pages. */
    public const PDF_ROWS = 500;

    private const PORTION = 2000;

    /** The matching records, newest first. */
    abstract protected function records(ReportFilters $filters): QueryBuilder;

    /**
     * @param  Collection<int, stdClass>  $records
     * @return Collection<int, array<string, mixed>>
     */
    abstract protected function present(Collection $records): Collection;

    public function rows(ReportFilters $filters): Collection
    {
        return $this->present($this->records($filters)->limit(self::SCREEN_ROWS)->get());
    }

    public function count(ReportFilters $filters, Collection $shown): int
    {
        return $shown->count() < self::SCREEN_ROWS ? $shown->count() : $this->size($filters);
    }

    public function size(ReportFilters $filters): int
    {
        return $this->records($filters)->count();
    }

    public function portions(ReportFilters $filters): iterable
    {
        $records = $this->records($filters);
        $id = $records->from.'.id';

        foreach ($records->clone()->select($id)->cursor()->chunk(self::PORTION) as $portion) {
            yield $this->present($records->clone()->whereIntegerInRaw($id, $portion->pluck('id'))->get());
        }
    }
}
