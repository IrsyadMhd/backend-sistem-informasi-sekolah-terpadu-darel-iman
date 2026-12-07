#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# SIMSIT — SCRIPT UPDATE RUTIN BACKEND YANG AMAN (NON-DESTRUKTIF)
# ==============================================================================
# Aman dijalankan berulang kali di Staging maupun Production:
#   - TIDAK pernah menjalankan migrate:fresh, db:wipe, atau key:generate.
#   - Mendukung 2 mode:
#       1) Mode Easypanel / Docker Container (--easypanel)
#          Lewati git pull & composer install, langsung jalankan migrasi aman,
#          seeder navigasi, sinkronisasi permission, cache Laravel, & queue.
#       2) Mode VPS / Bare Metal (default jika direktori .git tersedia)
#          Jalankan git pull + composer install + seluruh langkah aman di atas.
#
# Contoh penggunaan:
#   Easypanel Console : bash staging-deploy-kit/04_update_backend_safe.sh --easypanel
#   VPS Staging       : bash staging-deploy-kit/04_update_backend_safe.sh
#   VPS + Health Check: API_HEALTH_URL="https://demoapi.dareliman.sch.id/api/health" \
#                       bash staging-deploy-kit/04_update_backend_safe.sh
# ==============================================================================

BACKEND_DIR="${BACKEND_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BRANCH="${BRANCH:-staging}"
API_HEALTH_URL="${API_HEALTH_URL:-}"
MODE="${MODE:-auto}" # auto | easypanel | vps
SYNC_WAKA_PERMISSIONS="${SYNC_WAKA_PERMISSIONS:-true}"
RUN_NAV_SEEDER="${RUN_NAV_SEEDER:-true}"

# ------------------------------------------------------------------------------
# Helper Output & Argumen
# ------------------------------------------------------------------------------
log_step() { printf '\n==> [%s] %s\n' "$1" "$2"; }
log_info() { printf '    [OK]   %s\n' "$1"; }
log_warn() { printf '    [WARN] %s\n' "$1"; }
log_err()  { printf '    [ERR]  %s\n' "$1" >&2; }

usage() {
  cat <<'EOF'
Penggunaan:
  bash staging-deploy-kit/04_update_backend_safe.sh [opsi]

Opsi:
  --easypanel              Mode container Easypanel (lewati git pull & composer install)
  --vps                    Mode VPS penuh (jalankan git pull & composer install)
  --branch <nama_branch>   Branch Git untuk mode VPS (default: staging)
  --health-url <url>       URL endpoint untuk cek HTTP setelah update
  --skip-waka-sync         Lewati sinkronisasi permission Wakil Kurikulum & Kesiswaan
  --skip-nav-seeder        Lewati AppNavigationSeeder
  -h, --help               Tampilkan bantuan ini
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --easypanel)
      MODE="easypanel"
      shift
      ;;
    --vps)
      MODE="vps"
      shift
      ;;
    --branch)
      BRANCH="${2:?Nilai --branch wajib diisi}"
      shift 2
      ;;
    --health-url)
      API_HEALTH_URL="${2:?Nilai --health-url wajib diisi}"
      shift 2
      ;;
    --skip-waka-sync)
      SYNC_WAKA_PERMISSIONS="false"
      shift
      ;;
    --skip-nav-seeder)
      RUN_NAV_SEEDER="false"
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      log_err "Opsi tidak dikenal: $1"
      usage
      exit 1
      ;;
  esac
done

# Deteksi mode otomatis: jika .git tidak ada (mis. Docker image Easypanel), pakai easypanel
if [[ "${MODE}" == "auto" ]]; then
  if [[ -d "${BACKEND_DIR}/.git" ]]; then
    MODE="vps"
  else
    MODE="easypanel"
  fi
fi

# ------------------------------------------------------------------------------
# [1/7] Validasi Lingkungan Backend
# ------------------------------------------------------------------------------
log_step "1/7" "Validasi direktori & konfigurasi backend (mode: ${MODE})"
cd "${BACKEND_DIR}"

if [[ ! -f "artisan" ]]; then
  log_err "File artisan tidak ditemukan di ${BACKEND_DIR}"
  exit 1
fi

if [[ ! -f ".env" && "${MODE}" == "vps" ]]; then
  log_err "File .env belum ditemukan di ${BACKEND_DIR}/.env"
  exit 1
elif [[ ! -f ".env" ]]; then
  log_info "Menggunakan environment variables dari container (tanpa file .env lokal)."
else
  log_info "File .env ditemukan."
fi

# ------------------------------------------------------------------------------
# [2/7] Sinkronisasi Kode Git (Khusus Mode VPS)
# ------------------------------------------------------------------------------
log_step "2/7" "Sinkronisasi kode backend"
if [[ "${MODE}" == "vps" ]]; then
  git fetch origin "${BRANCH}"
  git checkout "${BRANCH}"
  git pull --ff-only origin "${BRANCH}"
  log_info "Kode sinkron dengan origin/${BRANCH} ($(git rev-parse --short HEAD))."
else
  log_info "Dilewati (mode ${MODE}: kode sudah dibuild oleh Easypanel/Docker)."
fi

# ------------------------------------------------------------------------------
# [3/7] Dependensi Composer (Khusus Mode VPS)
# ------------------------------------------------------------------------------
log_step "3/7" "Dependensi Composer"
if [[ "${MODE}" == "vps" ]]; then
  composer install --no-dev --optimize-autoloader --no-interaction
  log_info "Composer selesai diinstall (mode produksi)."
else
  log_info "Dilewati (mode ${MODE}: vendor sudah dibuild di image Docker)."
fi

# ------------------------------------------------------------------------------
# [4/7] Migrasi Database Aman & Storage Link
# ------------------------------------------------------------------------------
log_step "4/7" "Migrasi database aman (tanpa reset data) & storage link"
php artisan migrate --force

if [[ "${RUN_NAV_SEEDER}" == "true" ]]; then
  php artisan db:seed --class=AppNavigationSeeder --force
  log_info "AppNavigationSeeder berhasil disinkronkan."
else
  log_info "AppNavigationSeeder dilewati (--skip-nav-seeder)."
fi

if [[ ! -L "public/storage" ]]; then
  php artisan storage:link || log_warn "storage:link gagal atau sudah terpasang."
else
  log_info "Symlink public/storage sudah tersedia."
fi

# ------------------------------------------------------------------------------
# [5/7] Sinkronisasi Permission Role Waka (Idempotent)
# ------------------------------------------------------------------------------
log_step "5/7" "Sinkronisasi permission role & reset cache Spatie"
if [[ "${SYNC_WAKA_PERMISSIONS}" == "true" ]]; then
  php artisan tinker --execute='
    $viewPermissions = \Spatie\Permission\Models\Permission::where("name", "like", "%.view")->pluck("name")->toArray();
    foreach (["Wakil Kurikulum", "Wakil Kesiswaan"] as $roleName) {
        $role = \Spatie\Permission\Models\Role::where("name", $roleName)->first();
        if ($role && !empty($viewPermissions)) {
            $role->givePermissionTo($viewPermissions);
        }
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    echo "Permission Waka tersinkron (" . count($viewPermissions) . " izin .view).\n";
  '
else
  php artisan permission:cache-reset >/dev/null 2>&1 || true
  log_info "Sinkronisasi Waka dilewati (--skip-waka-sync)."
fi

# ------------------------------------------------------------------------------
# [6/7] Optimasi Cache Laravel & Restart Queue Worker
# ------------------------------------------------------------------------------
log_step "6/7" "Optimasi cache Laravel & restart Queue Worker"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart || log_warn "Queue worker tidak aktif atau tidak perlu direstart."
log_info "Seluruh cache Laravel berhasil diperbarui."

# ------------------------------------------------------------------------------
# [7/7] Verifikasi Health Check (Opsional)
# ------------------------------------------------------------------------------
log_step "7/7" "Verifikasi selesai"
if [[ -n "${API_HEALTH_URL}" ]]; then
  if command -v curl >/dev/null 2>&1; then
    HTTP_CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 10 "${API_HEALTH_URL}" || echo '000')"
    log_info "Health Check (${API_HEALTH_URL}): HTTP ${HTTP_CODE}"
  else
    log_warn "curl tidak tersedia, health check dilewati."
  fi
fi

printf '\n==> Update backend (mode: %s, branch: %s) selesai dengan aman. Data database tetap utuh.\n' "${MODE}" "${BRANCH}"
