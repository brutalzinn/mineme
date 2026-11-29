#!/bin/sh
set -e

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is empty. Set it in .env.docker (php artisan key:generate --show)." >&2
    exit 1
fi

# Named volumes start empty, so recreate the directories Laravel expects.
mkdir -p storage/app/public storage/app/private storage/app/mineme-staging \
         storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
fi

exec "$@"
