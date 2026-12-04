#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr13-deploy
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=eef0f6ca588575142fd7a337cb3b58d3e80b7639
F="app/Http/Controllers/MaintenanceRequestController.php lang/ar.json lang/en.json resources/views/requests/create.blade.php resources/views/requests/edit.blade.php resources/views/requests/partials/equipment-filter-script.blade.php resources/views/requests/show.blade.php routes/web.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $A/public/pr13-status.txt; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
cd $D/src && cp --parents $F $A/
cd $A
{ /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"; /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"; } > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $A/public/pr13-status.txt
sleep 300
rm -f $A/public/pr13-status.txt
