#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# SCRIPT UPDATE RUTIN BACKEND YANG AMAN (TIDAK MENGHAPUS / RESET DATABASE)
# ==============================================================================
# Gunakan script ini untuk update kode rutin di Staging atau Production.
# (Jangan gunakan 01_deploy_backend_staging.sh jika database sudah berisi data.)
# ==============================================================================

BACKEND_DIR="${BACKEND_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BRANCH="${BRANCH:-staging}"
API_HEALTH_URL="${API_HEALTH_URL:-}"

echo "==> [1/6] Memeriksa file .env backend"
cd "${BACKEND_DIR}"
if [ ! -f ".env" ]; then
  echo "    [ERROR] File .env belum ditemukan di ${BACKEND_DIR}/.env"
  exit 1
fi

echo "==> [2/6] Sinkronisasi kode backend dari branch: ${BRANCH}"
git fetch origin "${BRANCH}"
git checkout "${BRANCH}"
git pull --ff-only origin "${BRANCH}"

echo "==> [3/6] Install dependensi Composer (mode produksi)"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> [4/6] Migrasi aman (migrate --force) & sinkronisasi menu navigasi"
php artisan migrate --force
php artisan db:seed --class=AppNavigationSeeder --force
php artisan storage:link || true

echo "==> [5/6] Optimasi cache Laravel & restart Queue Worker"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart || true

echo "==> [6/6] Selesai!"
if [ -n "${API_HEALTH_URL}" ] && command -v curl >/dev/null 2>&1; then
  HTTP_CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 10 "${API_HEALTH_URL}" || echo '000')"
  echo "    Health Check (${API_HEALTH_URL}): HTTP ${HTTP_CODE}"
fi
echo "==> Update backend branch '${BRANCH}' selesai dengan aman (data DB tetap utuh)!"
