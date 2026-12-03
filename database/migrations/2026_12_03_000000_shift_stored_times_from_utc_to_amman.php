<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables whose time columns are framework bookkeeping, not user-facing times. */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions'];

    /** Times were saved while the app ran on UTC; move them to the wall-clock time of the configured zone (Asia/Amman is UTC+3 all year). */
    public function up(): void
    {
        $this->shift($this->offsetHours());
    }

    public function down(): void
    {
        $this->shift(-$this->offsetHours());
    }

    private function offsetHours(): int
    {
        return intdiv((int) now()->utcOffset(), 60);
    }

    private function shift(int $hours): void
    {
        if ($hours === 0) {
            return;
        }

        $sqlite = DB::getDriverName() === 'sqlite';

        DB::transaction(function () use ($hours, $sqlite) {
            foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
                if (in_array($table['name'], self::SKIP, true)) {
                    continue;
                }

                $columns = collect(Schema::getColumns($table['name']))
                    ->filter(fn (array $column) => in_array(strtolower($column['type_name']), ['datetime', 'timestamp'], true))
                    ->pluck('name');

                foreach ($columns as $column) {
                    $wrapped = DB::getQueryGrammar()->wrap($column);
                    $expression = $sqlite
                        ? "datetime({$wrapped}, '".sprintf('%+d', $hours)." hours')"
                        : "DATE_ADD({$wrapped}, INTERVAL {$hours} HOUR)";

                    DB::table($table['name'])->whereNotNull($column)->update([$column => DB::raw($expression)]);
                }
            }
        });
    }
};
