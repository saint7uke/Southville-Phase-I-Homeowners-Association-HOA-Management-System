#!/bin/sh
# Install privately at /home/u130796816/.hoa-deploy/run-certificate-mail-worker.sh.
umask 077
cd /home/u130796816/domains/southvillehoams.com/public_html || exit 1
exec 9>storage/framework/certificate-mail-worker.lock
/usr/bin/flock -n 9 || exit 0
{
    printf 'Started UTC: '
    /bin/date -u '+%Y-%m-%dT%H:%M:%SZ'
    /opt/alt/php83/usr/bin/php artisan hoa:work-certificate-pickup-mail --no-ansi
    pickup_exit_code=$?
    printf 'Finished UTC: '
    /bin/date -u '+%Y-%m-%dT%H:%M:%SZ'
    printf 'Exit code: %s\n' "$pickup_exit_code"
    exit "$pickup_exit_code"
} >/home/u130796816/.hoa-deploy/certificate-mail-last-run.log 2>&1
