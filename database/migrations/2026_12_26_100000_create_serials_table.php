<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Counters start after the highest number already given; rows without a number get one, and no given number changes. */
return new class extends Migration
{
    private const NUMBERED = [
        ['maintenance_requests', 'request_number', 'MR-', 5, 'created_at'],
        ['purchase_requests', 'number', 'PR-', 5, 'created_at'],
        ['goods_receipts', 'number', 'GR-', 5, 'received_at'],
        ['equipment', 'code', 'EQ-', 4, null],
        ['spare_parts', 'part_number', 'SP-', 4, null],
    ];

    public function up(): void
    {
        Schema::create('serials', function (Blueprint $table) {
            $table->string('series', 20)->primary();
            $table->unsignedBigInteger('last');
        });

        foreach (self::NUMBERED as [$table, $column, $prefix, $digits, $date]) {
            $last = [];
            $pattern = '/^('.$prefix.($date === null ? '' : '\d{4}-').')(\d{1,9})$/i';
            foreach (DB::table($table)->where($column, 'like', $prefix.'%')->pluck($column) as $number) {
                if (preg_match($pattern, $number, $match) === 1) {
                    $series = strtoupper($match[1]);
                    $last[$series] = max($last[$series] ?? 0, (int) $match[2]);
                }
            }

            $without = DB::table($table)->where(fn ($query) => $query->whereNull($column)->orWhere($column, ''))->orderBy('id')->get(['id', $date ?? 'id']);
            foreach ($without as $row) {
                $series = $prefix.($date === null ? '' : Carbon::parse($row->$date)->format('Y').'-');
                $last[$series] = ($last[$series] ?? 0) + 1;
                DB::table($table)->where('id', $row->id)->update([$column => $series.str_pad((string) $last[$series], $digits, '0', STR_PAD_LEFT)]);
            }

            foreach ($last as $series => $number) {
                DB::table('serials')->insert(['series' => $series, 'last' => $number]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('serials');
    }
};
