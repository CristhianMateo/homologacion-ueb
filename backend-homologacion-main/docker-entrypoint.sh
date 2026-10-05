#!/bin/sh
set -eu

# La clave se conserva entre despliegues; nunca se genera durante el arranque.
if [ -z "${APP_KEY:-}" ]; then
    echo "Falta APP_KEY. Copia la clave de la instalación original en Dokploy." >&2
    exit 1
fi

mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
gosu www-data php artisan config:cache --no-interaction
gosu www-data php artisan route:cache --no-interaction

if [ "$1" = "apache2-foreground" ]; then
    exec "$@"
fi
exec gosu www-data "$@"
