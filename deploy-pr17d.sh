#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr17d-deploy
S=$A/public/pr17d-status.txt
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=00be74a452de046886de911661ab686401315778
F="resources/views/equipment/labels.blade.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $S; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F
{
  cd $D/src && cp --parents $F $A/ && cd $A
  /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"
  /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"
} > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $S
sleep 300
rm -f $S
