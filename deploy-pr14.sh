#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr14-deploy
S=$A/public/pr14-status.txt
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=8019cd46f28c542c8f4cc4cca843c99532c3ef98
F="app/Http/Controllers/BranchController.php app/Http/Controllers/DashboardController.php app/Http/Controllers/DepartmentController.php app/Http/Controllers/EquipmentController.php app/Http/Controllers/MaintenanceRequestController.php app/Http/Controllers/ReportController.php app/Models/Branch.php app/Models/Department.php app/Models/Equipment.php app/Models/MaintenanceRequest.php app/Reports/CalibrationReport.php app/Reports/FoodSafetyReport.php app/Reports/ReportFilters.php app/Reports/StockReport.php app/Services/EquipmentImporter.php database/migrations/2026_12_07_000000_create_branches_table.php database/seeders/DatabaseSeeder.php lang/ar.json lang/en.json resources/views/branches/form.blade.php resources/views/branches/index.blade.php resources/views/components/layouts/app.blade.php resources/views/dashboard/index.blade.php resources/views/departments/form.blade.php resources/views/departments/index.blade.php resources/views/equipment/index.blade.php resources/views/reports/_filters.blade.php resources/views/requests/index.blade.php routes/web.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $S; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
cat > $D/branches.php <<'PHP'
<?php
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Branch;
Branch::query()->where('name_ar', 'الفرع الرئيسي')->update(['name_ar' => 'تلاع العلي', 'name_en' => "Tla'a Al Ali"]);
Branch::query()->firstOrCreate(['name_ar' => 'مرج الحمام'], ['name_en' => 'Marj Al Hamam', 'is_active' => true]);
foreach (Branch::withCount('departments')->orderBy('id')->get() as $b) {
    echo "branch {$b->id} {$b->name_ar} / {$b->name_en} departments={$b->departments_count}\n";
}
echo 'departments-without-branch='.App\Models\Department::query()->whereNull('branch_id')->count()."\n";
echo 'requests='.App\Models\MaintenanceRequest::query()->count().' users='.App\Models\User::query()->count()."\n";
PHP
{
  cd $D/src && cp --parents $F $A/ && cd $A
  /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"
  /usr/bin/php $D/branches.php; echo "branches-exit=$?"
  /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"
} > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $S
sleep 300
rm -f $S
