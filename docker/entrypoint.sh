#!/bin/sh
# Entrypoint Meowtopia. CONTAINER_ROLE: app | scheduler | queue
set -eu

cd /var/www/html
ROLE="${CONTAINER_ROLE:-app}"

as_www() {
    setpriv --reuid=www-data --regid=www-data --init-groups -- "$@"
}

# Volume storage bisa kosong saat pertama dibuat; siapkan struktur & izin.
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY kosong. Isi APP_KEY di file .env server (php artisan key:generate --show)." >&2
    exit 1
fi

# Cache config/route/view untuk setiap container (cepat, tidak menyentuh DB).
as_www php artisan config:cache
as_www php artisan route:cache
as_www php artisan view:cache
as_www php artisan storage:link --force >/dev/null 2>&1 || true

case "$ROLE" in
    app)
        if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
            # Tunggu database siap (maks ~60 detik), lalu migrate.
            i=0
            until as_www php artisan migrate --force --no-interaction; do
                i=$((i + 1))
                if [ "$i" -ge 12 ]; then
                    echo "Migrasi gagal setelah $i percobaan." >&2
                    exit 1
                fi
                echo "Database belum siap, coba lagi dalam 5 detik ($i/12)..." >&2
                sleep 5
            done
        fi
        exec "$@"
        ;;
    scheduler)
        exec setpriv --reuid=www-data --regid=www-data --init-groups -- php artisan schedule:work
        ;;
    queue)
        exec setpriv --reuid=www-data --regid=www-data --init-groups -- php artisan queue:work --sleep=3 --tries=3 --max-time=3600
        ;;
    *)
        exec "$@"
        ;;
esac
