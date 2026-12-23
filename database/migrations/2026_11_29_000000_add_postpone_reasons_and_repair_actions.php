<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, list<array{0: string, 1: string}>> */
    private const DEFAULTS = [
        'postpone_reasons' => [
            ['Waiting for spare parts', 'انتظار قطع غيار'],
            ['Waiting for the agent / supplier service', 'انتظار صيانة فنية من الوكيل'],
            ['Waiting for management approval', 'انتظار موافقة الإدارة'],
            ['Equipment in use / department not ready', 'المعدة قيد الاستخدام / القسم غير جاهز'],
            ['Needs another specialty', 'يحتاج تخصصاً آخر'],
            ['Other', 'أخرى'],
        ],
        'repair_actions' => [
            ['Repaired', 'تم الإصلاح'],
            ['Part replaced', 'تم تبديل قطعة'],
            ['Cleaned', 'تم التنظيف'],
            ['Adjusted / calibrated', 'تم الضبط / المعايرة'],
            ['Wiring / connection fixed', 'تم إصلاح التوصيلات'],
            ['Refrigerant recharged', 'تم تعبئة غاز التبريد'],
            ['Checked, no fault found', 'تم الفحص ولا يوجد عطل'],
            ['Other', 'أخرى'],
        ],
    ];

    public function up(): void
    {
        foreach (self::DEFAULTS as $name => $rows) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name_en', 100);
                $table->string('name_ar', 100);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            foreach ($rows as $i => [$en, $ar]) {
                DB::table($name)->insert([
                    'name_en' => $en, 'name_ar' => $ar, 'sort_order' => $i + 1, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->foreignId('postpone_reason_id')->nullable()->after('fault_cause_id')->constrained()->nullOnDelete();
            $table->foreignId('repair_action_id')->nullable()->after('postpone_reason_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repair_action_id');
            $table->dropConstrainedForeignId('postpone_reason_id');
        });
        Schema::dropIfExists('repair_actions');
        Schema::dropIfExists('postpone_reasons');
    }
};
