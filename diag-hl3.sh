#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/diag-hl3
S=$A/public/diag-026fef7a7ce1d06cd286e29a.txt
mkdir $D 2>/dev/null || exit 0
cat > $D/q.php <<'PHP'
<?php
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$mr = App\Models\MaintenanceRequest::find(295);
foreach (App\Models\User::where('is_active',1)->get() as $u) {
  echo $u->id,' ',$u->username,' ',$u->role->value,' dept=',$u->department_id,' canManage=',(int)$u->canManage(),' close=',(int)$u->can('requests.close'),' visible=',(int)App\Models\MaintenanceRequest::visibleTo($u)->whereKey(295)->exists(),' requesterSide=',(int)$mr->isRequesterSide($u),' reopen=',(int)$mr->canReopen($u),"\n";
}
echo 'tables: ', json_encode(collect(DB::select('show tables'))->map(fn($t)=>array_values((array)$t)[0])->filter(fn($n)=>str_contains($n,'timeline')||str_contains($n,'permission')||str_contains($n,'role'))->values()), "\n";
foreach (['request_timeline','request_timelines'] as $t) { try { echo $t,': ',json_encode(DB::table($t)->where('request_id',295)->orWhere('maintenance_request_id',295)->get(), JSON_UNESCAPED_UNICODE),"\n"; } catch (\Throwable $e) { echo $t,' ERR ',substr($e->getMessage(),0,120),"\n"; } }
echo 'activity: ', json_encode(DB::table('activity_logs')->where('created_at','>=','2026-12-18 13:50:00')->orderBy('id')->get(), JSON_UNESCAPED_UNICODE), "\n";
PHP
cd $A && /usr/bin/php $D/q.php > $S 2>&1
rm -rf $D
sleep 600
rm -f $S
