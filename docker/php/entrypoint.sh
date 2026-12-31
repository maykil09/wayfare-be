#!/bin/sh
set -e

mkdir -p \
    storage/app/public \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chmod -R ug+rwx storage bootstrap/cache 2>/dev/null || true

if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    # Workers run as www-data, which cannot write here, and they do not need the link.
    ln -s ../storage/app/public public/storage 2>/dev/null || true
fi

if [ -n "${DB_HOST}" ] && [ "${SKIP_DB_WAIT}" != "true" ]; then
    echo "Waiting for PostgreSQL at ${DB_HOST}:${DB_PORT:-5432}..."
    attempts=0
    until php -r '
        $host = getenv("DB_HOST");
        $port = getenv("DB_PORT") ?: "5432";
        $database = getenv("DB_DATABASE");
        $username = getenv("DB_USERNAME");
        $password = getenv("DB_PASSWORD");
        try {
            new PDO("pgsql:host={$host};port={$port};dbname={$database}", $username, $password);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    '; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge 60 ]; then
            echo "PostgreSQL did not become ready in time."
            exit 1
        fi
        sleep 1
    done
    echo "PostgreSQL is ready."
fi

exec "$@"
