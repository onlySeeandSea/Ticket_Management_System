#!/bin/sh
# Container entrypoint for Render (and any other Docker host).
set -e

cd /var/www/html

# Render's generateValue gives a random string; Laravel needs a 32-byte key.
# Accept a proper "base64:..." key as-is, otherwise derive one deterministically.
case "$APP_KEY" in
    base64:*) ;;
    "") echo "APP_KEY is not set" >&2; exit 1 ;;
    *) APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"; export APP_KEY ;;
esac

# Render provides the public URL; use it unless APP_URL was set explicitly.
if [ -z "$APP_URL" ] && [ -n "$RENDER_EXTERNAL_URL" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

# Apache listens on the port Render assigns.
PORT="${PORT:-10000}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan migrate --force
php artisan db:seed --force
php artisan helpdesk:sync-permissions || true
php artisan helpdesk:bootstrap-admin || true
if [ "$DEMO_ALLOW_PRODUCTION" = "true" ]; then
    php artisan db:seed --class=DemoSeeder --force || echo "DemoSeeder failed; continuing" >&2
fi

chown -R www-data:www-data storage bootstrap/cache

# Database queue worker (mail, notifications) alongside the web server.
su -s /bin/sh www-data -c "php artisan queue:work --sleep=3 --tries=3 --max-time=3600" &

exec apache2-foreground
