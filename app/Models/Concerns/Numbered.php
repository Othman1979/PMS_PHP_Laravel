<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Gives every new row the next number of its series, unless someone typed one. A number is given once: not again after its
 * row is deleted, and not to two people at the same moment. The counters are in the `serials` table.
 */
trait Numbered
{
    /** @return array{column: string, series: string, digits: int} */
    abstract protected static function numbering(): array;

    protected static function bootNumbered(): void
    {
        static::saving(function (self $row): void {
            ['column' => $column, 'series' => $series] = static::numbering();
            if ($row->exists && ! $row->hasAttribute($column)) {
                return;
            }
            if (blank($row->$column)) {
                $row->$column = $row->getOriginal($column) ?: static::takeNumber();
            } elseif ($row->isDirty($column) && preg_match('/^'.$series.'(\d{1,9})$/i', $row->$column, $typed) === 1) {
                static::advance("CASE WHEN serials.last < {$typed[1]} THEN {$typed[1]} ELSE serials.last END", (int) $typed[1]);
            }
        });
    }

    /** The number the next row will probably get, to show in an empty form. */
    public static function nextNumber(): string
    {
        return static::formatNumber((int) DB::table('serials')->where('series', static::numbering()['series'])->value('last') + 1);
    }

    private static function takeNumber(): string
    {
        return DB::transaction(function (): string {
            do {
                static::advance('serials.last + 1', 1);
                $number = static::formatNumber((int) DB::table('serials')->where('series', static::numbering()['series'])->value('last'));
            } while (static::query()->where(static::numbering()['column'], $number)->exists());

            return $number;
        });
    }

    /** One statement for a new and a known series, so that two people adding at once wait for each other. */
    private static function advance(string $last, int $first): void
    {
        DB::table('serials')->upsert([['series' => static::numbering()['series'], 'last' => $first]], ['series'], ['last' => DB::raw($last)]);
    }

    private static function formatNumber(int $number): string
    {
        ['series' => $series, 'digits' => $digits] = static::numbering();

        return $series.str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
    }
}
