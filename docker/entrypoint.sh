#!/usr/bin/env sh
set -eu

export PORT="${PORT:-10000}"

# Fallback otomatis untuk URL Render / Railway dan DATABASE_URL (Neon)
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL}"
elif [ -z "${APP_URL:-}" ] && [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
    export APP_URL="https://${RAILWAY_PUBLIC_DOMAIN}"
fi

# Izinkan host healthcheck & domain publik Railway di middleware TrustHosts
if [ -n "${RAILWAY_PROJECT_ID:-}${RAILWAY_ENVIRONMENT_ID:-}${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
    RAILWAY_HOSTS="healthcheck.railway.app,*.up.railway.app"
    if [ -n "${SIMANTAP_TRUSTED_HOSTS:-}" ]; then
        export SIMANTAP_TRUSTED_HOSTS="${SIMANTAP_TRUSTED_HOSTS},${RAILWAY_HOSTS}"
    else
        export SIMANTAP_TRUSTED_HOSTS="${RAILWAY_HOSTS}"
    fi
fi

if [ -z "${DB_URL:-}" ] && [ -n "${DATABASE_URL:-}" ]; then
    export DB_URL="${DATABASE_URL}"
fi

# Pastikan direktori storage & cache siap dan dapat ditulis oleh www-data
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Jika memakai SQLite sementara, pastikan berkas database tersedia
if [ "${DB_CONNECTION:-pgsql}" = "sqlite" ]; then
    SQLITE_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    if [ "${SQLITE_PATH}" != ":memory:" ]; then
        mkdir -p "$(dirname "${SQLITE_PATH}")"
        [ -f "${SQLITE_PATH}" ] || touch "${SQLITE_PATH}"
    fi
fi

# Pengaman: jika APP_KEY belum diisi di environment, buat sementara agar boot tidak crash
if [ -z "${APP_KEY:-}" ]; then
    echo "[SIMANTAP] PERINGATAN: APP_KEY kosong — membuat kunci sementara. Set APP_KEY permanen di Render agar sesi tidak reset saat restart." >&2
    export APP_KEY="$(php artisan key:generate --show --no-interaction)"
fi

# Render konfigurasi Nginx sesuai PORT dinamis
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/sites-enabled/default

# Buat symlink public/storage
php artisan storage:link --force >/dev/null 2>&1 || true

# Cache konfigurasi, route, dan view dengan env final
php artisan config:clear >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Jalankan migrasi otomatis (dengan retry singkat untuk cold wake-up Neon PostgreSQL)
# Menggunakan koneksi direct (unpooled) bila tersedia sesuai praktik terbaik Neon PgBouncer
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    MIGRATE_DB_FLAG=""
    if [ "${DB_CONNECTION:-pgsql}" = "pgsql" ] && [ -n "${DATABASE_URL_UNPOOLED:-}${DB_URL_UNPOOLED:-}" ]; then
        MIGRATE_DB_FLAG="--database=pgsql_direct"
    fi
    echo "[SIMANTAP] Menjalankan migrasi basis data..."
    ATTEMPT=1
    MAX_ATTEMPTS=5
    until php artisan migrate ${MIGRATE_DB_FLAG} --force --no-interaction; do
        if [ "${ATTEMPT}" -ge "${MAX_ATTEMPTS}" ]; then
            echo "[SIMANTAP] Migrasi gagal setelah ${MAX_ATTEMPTS} percobaan." >&2
            exit 1
        fi
        echo "[SIMANTAP] Koneksi database belum siap (percobaan ${ATTEMPT}/${MAX_ATTEMPTS}), mencoba lagi dalam 3 detik..." >&2
        ATTEMPT=$((ATTEMPT + 1))
        sleep 3
    done
fi

# Opsional: isi data demo otomatis HANYA jika tabel users masih kosong (aman saat restart/redeploy)
if [ "${AUTO_SEED_DEMO:-false}" = "true" ]; then
    USER_COUNT="$(php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo \App\Models\User::query()->count();
    ' 2>/dev/null || echo "skip")"

    if [ "${USER_COUNT}" = "0" ]; then
        echo "[SIMANTAP] Tabel users masih kosong — menjalankan DatabaseSeeder untuk data uji coba..."
        php artisan db:seed --force --no-interaction || echo "[SIMANTAP] Seeder dilewati/gagal (cek APP_ENV atau SIMANTAP_ALLOW_SEED)." >&2
    else
        echo "[SIMANTAP] Data pengguna sudah ada (${USER_COUNT}) — melewati auto-seed utama."
        NEED_DEMO_CONTEXT="$(php -r '
            require "vendor/autoload.php";
            $app = require "bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $missing = \App\Models\JadwalPelajaran::query()->count() === 0
                || \App\Models\Rombel::query()->count() === 0
                || \App\Models\SekolahSettings::query()->count() === 0;
            echo $missing ? "yes" : "no";
        ' 2>/dev/null || echo "no")"
        if [ "${NEED_DEMO_CONTEXT}" = "yes" ]; then
            echo "[SIMANTAP] Melengkapi konteks demo (sekolah SMP, rombel, jadwal, CBT)..."
            php artisan db:seed --class=DemoJadwalSeeder --force --no-interaction || true
        fi
    fi
fi

# Pastikan izin berkas milik www-data sebelum menjalankan server
chown -R www-data:www-data storage bootstrap/cache
if [ "${DB_CONNECTION:-pgsql}" = "sqlite" ] && [ -n "${SQLITE_PATH:-}" ] && [ -f "${SQLITE_PATH}" ]; then
    chown www-data:www-data "${SQLITE_PATH}"
fi

echo "[SIMANTAP] Memulai PHP-FPM dan Nginx pada port ${PORT} (APP_URL=${APP_URL:-unset})..."
php-fpm -D
exec nginx -g 'daemon off;'
