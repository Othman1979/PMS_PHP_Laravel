#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr17-deploy
S=$A/public/pr17-status.txt
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=9f15653ffb34d11c5268be3b8929c7c22d70e3e4
F="app/Http/Controllers/EquipmentController.php app/Models/ActivityLog.php app/Models/Equipment.php database/migrations/2026_12_14_230343_add_label_printed_at_to_equipment_table.php lang/ar.json lang/en.json resources/views/equipment/index.blade.php resources/views/equipment/labels.blade.php routes/web.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $S; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
{
  cd $D/src && cp --parents $F $A/ && cd $A
  /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"
  /usr/bin/php artisan migrate:status | grep label_printed; echo "equipment=$(/usr/bin/php artisan tinker --execute "echo App\\Models\\Equipment::count();" 2>&1)"
  /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"
} > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $S
sleep 300
rm -f $S
