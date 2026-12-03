<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** A permanent-repair follow-up is due at the end of the agreed calendar date; the time shift moved it past midnight. */
    public function up(): void
    {
        DB::table('maintenance_requests as follow_up')
            ->join('maintenance_requests as original', 'original.id', '=', 'follow_up.follow_up_of_id')
            ->whereNotNull('original.permanent_repair_due')
            ->get(['follow_up.id', 'original.permanent_repair_due'])
            ->each(fn (object $row) => DB::table('maintenance_requests')->where('id', $row->id)
                ->update(['due_at' => Carbon::parse($row->permanent_repair_due)->endOfDay()->format('Y-m-d H:i:s')]));
    }

    public function down(): void {}
};
