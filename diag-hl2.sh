#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/diag-hl2
S=$A/public/diag-f813ea6dc064c456383ee5e8.txt
mkdir $D 2>/dev/null || exit 0
cat > $D/q.php <<'PHP'
<?php
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
foreach ([294,295] as $id) {
  $r = (array) DB::table('maintenance_requests')->find($id);
  echo json_encode($r, JSON_UNESCAPED_UNICODE), "\n";
  if ($r['department_id'] ?? null) echo 'dept: ', json_encode(DB::table('departments')->find($r['department_id']), JSON_UNESCAPED_UNICODE), "\n";
}
echo 'branches: ', json_encode(DB::table('branches')->get(), JSON_UNESCAPED_UNICODE), "\n";
echo 'marj depts: ', json_encode(DB::table('departments')->whereNotIn('branch_id', DB::table('branches')->orderBy('id')->limit(1)->pluck('id'))->orWhereNull('branch_id')->get(['id','name','branch_id','is_active']), JSON_UNESCAPED_UNICODE), "\n";
$mr = App\Models\MaintenanceRequest::find(295);
foreach (App\Models\User::where('is_active',1)->whereIn('role',['Admin','MaintenanceManager','Coordinator','DepartmentManager'])->get() as $u) {
  echo $u->id,' ',$u->username,' ',$u->role->value,' canManage=',(int)$u->canManage(),' close=',(int)$u->can('requests.close'),' visible=',(int)App\Models\MaintenanceRequest::visibleTo($u)->whereKey(295)->exists(),' requesterSide=',(int)$mr->isRequesterSide($u),"\n";
}
echo 'timeline-last: ', json_encode(DB::table('request_timelines')->where('maintenance_request_id',295)->orderByDesc('id')->first(), JSON_UNESCAPED_UNICODE), "\n";
PHP
cd $A && /usr/bin/php $D/q.php > $S 2>&1
grep -E "^\[2026-12-1[5-9]" storage/logs/laravel.log 2>/dev/null | tail -20 | cut -c1-500 >> $S
rm -rf $D
sleep 600
rm -f $S
