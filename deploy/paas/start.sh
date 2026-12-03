#!/usr/bin/env bash
# ============================================================================
#  SIMANTAP — Start command untuk platform PaaS (satu container).
#
#  Urutan: link storage → (opsional) migrasi → cache konfigurasi/rute/view →
#  jalankan server PHP di 0.0.0.0:$PORT (wajib 0.0.0.0, bukan 127.0.0.1).
#
#  Variabel yang dibaca:
#    PORT            port HTTP dari platform (default 8000)
#    RUN_MIGRATIONS  "true" (default) = jalankan `artisan migrate --force` saat boot
#    PHP_CLI_SERVER_WORKERS  jumlah worker server bawaan PHP (mis. 4)
# ============================================================================
set -euo pipefail

cd "$(dirname "$0")/../.."

PORT="${PORT:-8000}"
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"

echo "[simantap] APP_ENV=${APP_ENV} PORT=${PORT} PHP=$(php -v | head -1)"

# public/storage tidak ada di repo (gitignored) — buat ulang setiap boot.
php artisan storage:link --force >/dev/null 2>&1 || php artisan storage:link >/dev/null 2>&1 || true

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  echo "[simantap] migrate --force (tanpa --seed)"
  php artisan migrate --force
else
  echo "[simantap] RUN_MIGRATIONS=false — migrasi dilewati"
fi

# Cache dibuat SAAT RUNTIME (setelah env platform tersedia), bukan saat build,
# supaya nilai APP_KEY/DB/APP_URL tidak ikut ter-bake salah.
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "[simantap] menyajikan di http://0.0.0.0:${PORT}"
exec php artisan serve --host=0.0.0.0 --port="${PORT}"
