#!/bin/bash
A=/home/u468557257/domains/darkgreen-cattle-882066.hostingersite.com/public_html
D=$A/storage/app/pr12b-deploy
S=$A/public/pr12b-status.txt
mkdir -p $A/storage/app
mkdir $D 2>/dev/null || exit 0
SHA=5f979356ecd31a278b382ebf66f95b783151bbb2
F="database/migrations/2026_12_03_000000_shift_stored_times_from_utc_to_amman.php database/migrations/2026_12_03_000001_restore_follow_up_due_times_to_end_of_agreed_day.php"
mkdir -p $D/src
curl -sSL https://codeload.github.com/Othman1979/PMS_PHP_Laravel/tar.gz/$SHA | tar xz -C $D/src --strip-components=1 || { echo DOWNLOAD-FAILED > $S; exit 1; }
cd $A && tar czf $D/backup.tgz --ignore-failed-read $F .env
{
  echo "env-tz-before: $(grep -c '^APP_TIMEZONE=' .env)"
  sed -i 's#^APP_TIMEZONE=.*#APP_TIMEZONE=Asia/Amman#' .env
  cd $D/src && cp --parents $F $A/ && cd $A
  /usr/bin/php artisan optimize:clear; echo "clear-exit=$?"
  /usr/bin/php artisan tinker --execute 'echo "before-latest=".App\Models\MaintenanceRequest::whereNotNull("follow_up_of_id")->pluck("due_at","id")."\n";'
  /usr/bin/php artisan migrate --force; echo "migrate-exit=$?"
  /usr/bin/php artisan tinker --execute 'echo "after-latest=".App\Models\MaintenanceRequest::whereNotNull("follow_up_of_id")->pluck("due_at","id")."\nnow=".now()."\ntz=".config("app.timezone")."\n";'
} > $D/log 2>&1
rm -rf $D/src
{ cat $D/log; echo "DEPLOYED-$SHA"; } > $S
sleep 300
rm -f $S
