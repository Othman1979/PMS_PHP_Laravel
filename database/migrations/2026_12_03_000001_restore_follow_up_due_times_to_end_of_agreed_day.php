<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** A permanent-repair follow-up is due at the end of its agreed calendar date; the time shift moved it past midnight. */
    public function up(): void
    {
        $hours = intdiv((int) now()->utcOffset(), 60);

        if ($hours === 0) {
            return;
        }

        DB::table('maintenance_requests')->whereNotNull('follow_up_of_id')->whereNotNull('due_at')->get(['id', 'due_at'])
            ->each(function (object $row) use ($hours) {
                $agreed = Carbon::parse($row->due_at)->subHours($hours);

                if ($agreed->format('H:i:s') === '23:59:59') {
                    DB::table('maintenance_requests')->where('id', $row->id)->update(['due_at' => $agreed->format('Y-m-d H:i:s')]);
                }
            });
    }

    public function down(): void {}
};
