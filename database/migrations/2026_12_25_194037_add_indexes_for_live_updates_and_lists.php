<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->index('updated_at');
            $table->index(['archived_at', 'created_at']);
        });
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropIndex(['updated_at']);
            $table->dropIndex(['archived_at', 'created_at']);
        });
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'id']);
        });
    }
};
