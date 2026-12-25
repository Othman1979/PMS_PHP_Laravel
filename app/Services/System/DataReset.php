<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class DataReset
{
    private const TABLES = [
        'request_technicians', 'request_timelines', 'request_attachments', 'request_parts_used', 'checklist_results',
        'stock_movements', 'goods_receipt_items', 'goods_receipts', 'purchase_request_items', 'purchase_requests',
        'maintenance_requests', 'preventive_maintenance_plans', 'equipment_calibrations', 'equipment', 'spare_parts',
        'user_notifications', 'activity_logs',
    ];

    /** @return int rows deleted */
    public function run(): int
    {
        $deleted = 0;
        Schema::withoutForeignKeyConstraints(function () use (&$deleted) {
            foreach (self::TABLES as $table) {
                $deleted += DB::table($table)->count();
                // Notification ids must keep growing: the Android app remembers the last one it has shown.
                $table === 'user_notifications' ? DB::table($table)->delete() : DB::table($table)->truncate();
            }
            DB::table('serials')->delete();
        });
        $this->deleteUploads(public_path('uploads'));

        return $deleted;
    }

    private function deleteUploads(string $uploads): void
    {
        if (! File::isDirectory($uploads.'/branding')) {
            File::deleteDirectory($uploads);

            return;
        }
        foreach (File::directories($uploads) as $folder) {
            if (basename($folder) !== 'branding') {
                File::deleteDirectory($folder);
            }
        }
    }
}
