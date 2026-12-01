#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr11-deploy
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=f2f6004710feaeed5f00d456c5827be6d36e22b0
F="public/css/site.css public/js/combo-select.js resources/views/components/layouts/app.blade.php resources/views/components/layouts/quick.blade.php resources/views/requests/create.blade.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $A/public/pr11-status.txt; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
cd $D/src && cp --parents $F $A/
cd $A
{ /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"; /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"; } > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $A/public/pr11-status.txt
sleep 300
rm -f $A/public/pr11-status.txt
