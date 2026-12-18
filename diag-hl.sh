#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/diag-hl
S=$A/public/diag-204eb7f4cf4e415783025ebf.txt
mkdir $D 2>/dev/null || exit 0
cat > $D/q.php <<'PHP'
<?php
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\MaintenanceRequest as M;
$rows = M::with(['equipment','department.branch','assignedTechnician','timeline'])
  ->where(fn($q)=>$q->where('description','like','%هيلاندر%')->orWhere('description','like','%هلاندر%')->orWhere('description','like','%خلاط%')
     ->orWhereHas('equipment', fn($e)=>$e->where('name','like','%هيلاندر%')->orWhere('name','like','%هلاندر%')->orWhere('name','like','%خلاط%')))
  ->where('created_at','>=',now()->subDays(3))->get();
if ($rows->isEmpty()) { $rows = M::with(['equipment','department.branch','assignedTechnician','timeline'])->where('created_at','>=',today())->get(); echo "NO-MATCH, today's requests:\n"; }
foreach ($rows as $r) {
  echo json_encode(['id'=>$r->id,'no'=>$r->request_number,'status'=>$r->status->value,'desc'=>$r->description,'dept'=>$r->department?->name,'branch'=>$r->department?->branch?->name,
   'equip'=>$r->equipment?->name,'food_contact'=>$r->equipment?->food_contact,'released_at'=>$r->released_at,'tech'=>$r->assignedTechnician?->username,'tech_role'=>$r->assignedTechnician?->role?->value,
   'team'=>$r->technicianIds(),'created'=>(string)$r->created_at,'completed_at'=>(string)$r->completed_at,'archived'=>(string)$r->archived_at,
   'timeline'=>$r->timeline->map(fn($t)=>[$t->status_from?->value ?? $t->status_from,$t->status_to?->value ?? $t->status_to,(string)$t->changed_at,$t->changed_by_id,$t->note])], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT), "\n";
}
PHP
cd $A && /usr/bin/php $D/q.php > $S 2>&1
grep -iE "ReleaseRequired|StateChanged|ValidationException|ERROR" storage/logs/laravel.log 2>/dev/null | tail -15 | cut -c1-400 >> $S
rm -rf $D
sleep 600
rm -f $S
