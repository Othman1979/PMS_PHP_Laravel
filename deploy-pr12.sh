#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr12-deploy
S=$A/public/pr12-status.txt
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=a9d22159aff1837c598240af5d5b57acc4394f06
F="config/app.php app/Http/Controllers/DashboardController.php database/migrations/2026_12_03_000000_shift_stored_times_from_utc_to_amman.php public/css/site.css"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $S; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F .env
{
  echo "env-tz-before: $(grep -c '^APP_TIMEZONE=' .env)"
  sed -i 's#^APP_TIMEZONE=.*#APP_TIMEZONE=Asia/Amman#' .env
  cd $D/src && cp --parents $F $A/ && cd $A
  /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"
  /usr/bin/php artisan tinker --execute 'echo "before-latest=".App\Models\MaintenanceRequest::latest("id")->value("created_at")."\n";'
  /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"
  /usr/bin/php artisan tinker --execute 'echo "after-latest=".App\Models\MaintenanceRequest::latest("id")->value("created_at")."\nnow=".now()."\ntz=".config("app.timezone")."\n";'
} > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $S
sleep 300
rm -f $S
