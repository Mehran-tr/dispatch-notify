#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then
    if [ "$APP_ENV" != 'prod' ] && [ ! -f vendor/autoload_runtime.php ]; then
        composer install --prefer-dist --no-progress --no-interaction
    fi

    echo 'Waiting for the database...'
    ATTEMPTS=60
    until [ $ATTEMPTS -eq 0 ] || php bin/console dbal:run-sql -q 'SELECT 1' >/dev/null 2>&1; do
        sleep 1
        ATTEMPTS=$((ATTEMPTS - 1))
    done

    if [ $ATTEMPTS -eq 0 ]; then
        echo 'The database is not reachable.' >&2
        exit 1
    fi

    # Single-instance convenience. With several replicas, run migrations as a separate
    # release step (e.g. a Kubernetes Job) instead of on every container start.
    if [ "${RUN_MIGRATIONS:-1}" = '1' ]; then
        php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    fi
fi

exec docker-php-entrypoint "$@"
