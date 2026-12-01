#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr11b-deploy
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=7eeea4d1c781e8117304648392496d85b9fbf661
F="public/js/combo-select.js"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $A/public/pr11b-status.txt; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
cd $D/src && cp --parents $F $A/
cd $A
{ /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"; /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"; } > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $A/public/pr11b-status.txt
sleep 300
rm -f $A/public/pr11b-status.txt
