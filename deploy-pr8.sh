#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr8-deploy
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=096ba1a487da4dc5db2c51fcdcb5492316ec2f5d
F="app/Http/Controllers/DashboardController.php app/Http/Controllers/SettingController.php app/Models/Setting.php lang/ar.json lang/en.json public/js/live.js resources/views/components/live-scripts.blade.php resources/views/dashboard/index.blade.php resources/views/requests/index.blade.php resources/views/settings/general.blade.php routes/web.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $A/public/pr8-status.txt; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
cd $D/src && cp --parents $F $A/
cd $A
{ /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"; /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"; } > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $A/public/pr8-status.txt
sleep 300
rm -f $A/public/pr8-status.txt
