<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Requests raised against a piece of equipment belong to the department that owns that equipment. */
    public function up(): void
    {
        DB::table('equipment')->whereNotNull('department_id')->get(['id', 'department_id'])
            ->each(fn (object $equipment) => DB::table('maintenance_requests')
                ->where('equipment_id', $equipment->id)
                ->where('department_id', '!=', $equipment->department_id)
                ->update(['department_id' => $equipment->department_id]));
    }

    public function down(): void {}
};
