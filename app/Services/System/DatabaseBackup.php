<?php

namespace App\Services\System;

use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** SQL dump written in PHP, because shared hosting offers no mysqldump. */
class DatabaseBackup
{
    private const CHUNK = 200;

    public function fileName(): string
    {
        return 'cmms-backup-'.now()->format('Ymd-Hi').'.sql.gz';
    }

    /** @return Generator<int, string> the dump, compressed as it is read: years of data shrink to about a tenth */
    public function stream(): Generator
    {
        $gzip = deflate_init(ZLIB_ENCODING_GZIP);
        foreach ($this->sql() as $part) {
            yield deflate_add($gzip, $part, ZLIB_NO_FLUSH);
        }
        yield deflate_add($gzip, '', ZLIB_FINISH);
    }

    /** @return Generator<int, string> */
    private function sql(): Generator
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();
        $pdo = $conn->getPdo();
        $grammar = $conn->getQueryGrammar();

        yield '-- CMMS backup '.now()->toDateTimeString()." ({$driver})\n";
        if ($driver === 'mysql') {
            yield "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        }

        foreach ($this->tables($driver) as $table => $create) {
            $wrapped = $grammar->wrapTable($table);
            yield "DROP TABLE IF EXISTS {$wrapped};\n{$create};\n\n";

            foreach ($conn->table($table)->cursor()->chunk(self::CHUNK) as $rows) {
                $columns = implode(', ', array_map($grammar->wrap(...), array_keys((array) $rows->first())));
                $values = $rows->map(fn (object $row) => '('.implode(', ', array_map(fn (mixed $value) => $this->literal($pdo, $value), (array) $row)).')');
                yield "INSERT INTO {$wrapped} ({$columns}) VALUES\n".$values->implode(",\n").";\n";
            }
            yield "\n";
        }

        if ($driver === 'mysql') {
            yield "SET FOREIGN_KEY_CHECKS=1;\n";
        }
    }

    public function toFile(string $directory): string
    {
        File::ensureDirectoryExists($directory);
        $path = rtrim($directory, '/').'/'.$this->fileName();
        $handle = fopen($path, 'wb');
        foreach ($this->stream() as $chunk) {
            fwrite($handle, $chunk);
        }
        fclose($handle);

        return $path;
    }

    public function prune(string $directory, int $keep): int
    {
        if (! File::isDirectory($directory)) {
            return 0;
        }
        $files = collect(File::files($directory))
            ->filter(fn ($f) => Str::startsWith($f->getFilename(), 'cmms-backup-') && in_array($f->getExtension(), ['gz', 'sql'], true))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();
        $old = $files->slice(max(0, $keep));
        $old->each(fn ($f) => File::delete($f->getPathname()));

        return $old->count();
    }

    /** @return array<string, string> table => CREATE statement */
    private function tables(string $driver): array
    {
        if ($driver === 'sqlite') {
            return collect(DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"))
                ->mapWithKeys(fn ($r) => [$r->name => $r->sql])->all();
        }

        $tables = [];
        foreach (DB::select('SHOW TABLES') as $row) {
            $name = (string) array_values((array) $row)[0];
            $create = (array) DB::selectOne("SHOW CREATE TABLE `{$name}`");
            $tables[$name] = (string) ($create['Create Table'] ?? $create['Create View'] ?? '');
        }

        return $tables;
    }

    private function literal(\PDO $pdo, mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_int($value) || is_float($value) => (string) $value,
            is_bool($value) => $value ? '1' : '0',
            default => $pdo->quote((string) $value),
        };
    }
}
