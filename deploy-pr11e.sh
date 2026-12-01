#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr11e-deploy
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=0d0c960727b5ec1c8ac3535783c0a88fc4d939ce
F="public/js/combo-select.js public/css/site.css resources/views/components/layouts/app.blade.php resources/views/components/layouts/quick.blade.php lang/ar.json lang/en.json"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $A/public/pr11e-status.txt; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
cd $D/src && cp --parents $F $A/
cd $A
{ /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"; /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"; } > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $A/public/pr11e-status.txt
sleep 300
rm -f $A/public/pr11e-status.txt
