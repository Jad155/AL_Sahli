#!/bin/sh
set -e
cd /var/www/html

# Apache listens on the port the platform gives us (Railway/Render set $PORT)
PORT="${PORT:-8080}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Laravel boot
php artisan storage:link --force || true
php artisan config:clear
php artisan migrate --force

# Seed only when you ask for it (set RUN_SEED=true once, then delete it)
if [ "${RUN_SEED}" = "true" ]; then
  php artisan db:seed --force || echo "db:seed failed (probably already seeded) - continuing"
fi

# Warns in the deploy log when product photos would be lost on the next deploy
php artisan images:check || true

php artisan config:cache
php artisan route:cache || true
php artisan view:cache || true
php artisan event:cache || true

chown -R www-data:www-data storage bootstrap/cache

# Scheduler: expired drafts (every minute) and the daily database backup.
# Runs as www-data so the log files stay writable for Apache, and restarts if it ever stops.
(while true; do su -s /bin/sh www-data -c "/usr/local/bin/php artisan schedule:work" || true; sleep 5; done) &

rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
a2enmod mpm_prefork
exec apache2-foreground
