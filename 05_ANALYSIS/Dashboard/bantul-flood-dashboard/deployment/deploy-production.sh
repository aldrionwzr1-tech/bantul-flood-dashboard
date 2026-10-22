#!/usr/bin/env bash
# =============================================================================
# BANTUL FLOOD INTELLIGENCE — DEPLOYMENT SCRIPT PRODUKSI
# Diskominfo Kabupaten Bantul
# Versi    : 1.0.0
# PHP      : 8.3 | Laravel : 13 | Nginx | Ubuntu 22.04 LTS
# Jalankan : sudo bash deploy-production.sh
# =============================================================================

set -euo pipefail
IFS=$'\n\t'

# ─────────────────────────────────────────────────────────────────────────────
# KONFIGURASI — sesuaikan sebelum menjalankan
# ─────────────────────────────────────────────────────────────────────────────
APP_DIR="/var/www/bantul-flood-dashboard"
APP_USER="www-data"
APP_GROUP="www-data"
NGINX_CONF_SRC="${APP_DIR}/deployment/nginx-bantul-flood.conf"
NGINX_CONF_DST="/etc/nginx/sites-available/flood.bantulkab.go.id"
NGINX_SYMLINK="/etc/nginx/sites-enabled/flood.bantulkab.go.id"
PHP_FPM="php8.3-fpm"
PHP_BIN="php8.3"
ARTISAN="${APP_DIR}/artisan"
CRON_USER="www-data"
CRON_LINE="* * * * * cd ${APP_DIR} && ${PHP_BIN} artisan schedule:run >> /dev/null 2>&1"
LOG_FILE="/var/log/bantul-flood-deploy-$(date +%Y%m%d_%H%M%S).log"

# ─────────────────────────────────────────────────────────────────────────────
# UTILITAS WARNA & LOGGING
# ─────────────────────────────────────────────────────────────────────────────
RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'
BLUE='\033[0;34m'; CYAN='\033[0;36m'; BOLD='\033[1m'; NC='\033[0m'

log()     { echo -e "${BLUE}[$(date '+%H:%M:%S')]${NC} $*" | tee -a "${LOG_FILE}"; }
success() { echo -e "${GREEN}[✓]${NC} $*"               | tee -a "${LOG_FILE}"; }
warn()    { echo -e "${YELLOW}[!]${NC} $*"               | tee -a "${LOG_FILE}"; }
error()   { echo -e "${RED}[✗] ERROR:${NC} $*"           | tee -a "${LOG_FILE}"; exit 1; }
header()  { echo -e "\n${BOLD}${CYAN}══════ $* ══════${NC}" | tee -a "${LOG_FILE}"; }

# ─────────────────────────────────────────────────────────────────────────────
# 0. PRE-FLIGHT CHECKS
# ─────────────────────────────────────────────────────────────────────────────
header "0. PRE-FLIGHT CHECKS"

[[ $EUID -ne 0 ]] && error "Jalankan script ini sebagai root: sudo bash $0"

for cmd in nginx "${PHP_BIN}" npm node curl crontab; do
    command -v "$cmd" &>/dev/null || error "Perintah '$cmd' tidak ditemukan. Install terlebih dahulu."
done

[[ -d "${APP_DIR}" ]]         || error "Direktori aplikasi tidak ditemukan: ${APP_DIR}"
[[ -f "${NGINX_CONF_SRC}" ]] || error "File konfigurasi Nginx tidak ditemukan: ${NGINX_CONF_SRC}"
[[ -f "${ARTISAN}" ]]        || error "File artisan tidak ditemukan: ${ARTISAN}"

success "Pre-flight checks lulus. Log: ${LOG_FILE}"

# ─────────────────────────────────────────────────────────────────────────────
# 1. NGINX — TERAPKAN KONFIGURASI
# ─────────────────────────────────────────────────────────────────────────────
header "1. KONFIGURASI NGINX"

log "Menyalin konfigurasi Nginx ke sites-available..."
cp "${NGINX_CONF_SRC}" "${NGINX_CONF_DST}"
success "Konfigurasi disalin: ${NGINX_CONF_DST}"

log "Membuat symlink sites-enabled..."
ln -sf "${NGINX_CONF_DST}" "${NGINX_SYMLINK}"
success "Symlink aktif: ${NGINX_SYMLINK}"

log "Menghapus konfigurasi default jika ada..."
[[ -f /etc/nginx/sites-enabled/default ]] && rm -f /etc/nginx/sites-enabled/default && warn "default site dihapus"

log "Validasi sintaks Nginx..."
nginx -t 2>&1 | tee -a "${LOG_FILE}" || error "Sintaks Nginx tidak valid! Cek ${NGINX_CONF_DST}"
success "Sintaks Nginx valid."

log "Reload Nginx..."
systemctl reload nginx || error "Gagal reload Nginx"
success "Nginx berhasil di-reload."

# ─────────────────────────────────────────────────────────────────────────────
# 2. UJI GZIP — VERIFIKASI HEADER HTTP
# ─────────────────────────────────────────────────────────────────────────────
header "2. VERIFIKASI KOMPRESI GZIP"

DOMAIN="https://flood.bantulkab.go.id"
API_ENDPOINT="${DOMAIN}/api/dashboard"

log "Menguji endpoint: ${API_ENDPOINT}"
log "Menunggu server siap (5 detik)..."
sleep 5

RESPONSE_HEADERS=$(curl -sSI -H "Accept-Encoding: gzip, br" "${API_ENDPOINT}" \
    --max-time 15 --connect-timeout 10 2>&1 || true)

echo "──── Response Headers ────────────────────────────────────" | tee -a "${LOG_FILE}"
echo "${RESPONSE_HEADERS}" | tee -a "${LOG_FILE}"
echo "─────────────────────────────────────────────────────────" | tee -a "${LOG_FILE}"

if echo "${RESPONSE_HEADERS}" | grep -qi "Content-Encoding: gzip"; then
    success "✓ GZIP aktif: Header 'Content-Encoding: gzip' ditemukan"
elif echo "${RESPONSE_HEADERS}" | grep -qi "Content-Encoding: br"; then
    success "✓ Brotli aktif: Header 'Content-Encoding: br' ditemukan"
else
    warn "Header Content-Encoding tidak ditemukan — pastikan gzip dikonfigurasi di Nginx"
    warn "Menguji ukuran response tanpa kompresi..."
fi

log "Mengukur ukuran response terkompresi vs asli..."
SIZE_COMPRESSED=$(curl -sS -H "Accept-Encoding: gzip" "${API_ENDPOINT}" \
    -o /tmp/bantul_api_compressed.bin -w "%{size_download}" \
    --max-time 15 --connect-timeout 10 2>/dev/null || echo "0")
SIZE_RAW=$(curl -sS --compressed "${API_ENDPOINT}" \
    -o /tmp/bantul_api_raw.json -w "%{size_download}" \
    --max-time 15 --connect-timeout 10 2>/dev/null || echo "0")

SIZE_COMPRESSED_KB=$(( SIZE_COMPRESSED / 1024 ))
SIZE_RAW_KB=$(( SIZE_RAW / 1024 ))

log "Ukuran transfer (compressed) : ${SIZE_COMPRESSED_KB} KB"
log "Ukuran konten (decompressed)  : ${SIZE_RAW_KB} KB"

if [[ ${SIZE_COMPRESSED_KB} -lt 400 ]]; then
    success "✓ Ukuran terkompresi ${SIZE_COMPRESSED_KB} KB < 400 KB — TARGET TERCAPAI"
else
    warn "Ukuran terkompresi ${SIZE_COMPRESSED_KB} KB ≥ 400 KB — pertimbangkan tingkatkan gzip_comp_level"
fi

# ─────────────────────────────────────────────────────────────────────────────
# 3. HAK AKSES DIREKTORI STORAGE & BOOTSTRAP/CACHE
# ─────────────────────────────────────────────────────────────────────────────
header "3. HAK AKSES DIREKTORI"

log "Mengatur kepemilikan direktori aplikasi..."
chown -R "${APP_USER}:${APP_GROUP}" "${APP_DIR}"
success "Kepemilikan: ${APP_DIR} → ${APP_USER}:${APP_GROUP}"

log "Mengatur permission storage & bootstrap/cache..."
chmod -R 775 "${APP_DIR}/storage"
chmod -R 775 "${APP_DIR}/bootstrap/cache"
success "Permission 775 diterapkan pada storage/ dan bootstrap/cache/"

log "Mengatur permission file sensitif (600)..."
chmod 600 "${APP_DIR}/.env" 2>/dev/null || warn ".env tidak ditemukan, skip"
success "Permission .env = 600"

log "Memastikan direktori log dapat ditulis..."
mkdir -p "${APP_DIR}/storage/logs"
chmod -R 775 "${APP_DIR}/storage/logs"
touch "${APP_DIR}/storage/logs/laravel.log" 2>/dev/null || true
chown "${APP_USER}:${APP_GROUP}" "${APP_DIR}/storage/logs/laravel.log" 2>/dev/null || true
success "Direktori logs siap."

# ─────────────────────────────────────────────────────────────────────────────
# 4. CRON JOB — LARAVEL SCHEDULER
# ─────────────────────────────────────────────────────────────────────────────
header "4. KONFIGURASI CRON JOB LARAVEL SCHEDULER"

CRON_EXISTS=$(crontab -l -u "${CRON_USER}" 2>/dev/null | grep -F "${APP_DIR}" || true)

if [[ -n "${CRON_EXISTS}" ]]; then
    warn "Cron job Laravel sudah ada:"
    echo "${CRON_EXISTS}" | tee -a "${LOG_FILE}"
    warn "Menghapus entri lama dan menambahkan yang baru..."
    crontab -l -u "${CRON_USER}" 2>/dev/null \
        | grep -vF "${APP_DIR}" \
        | { cat; echo "${CRON_LINE}"; } \
        | crontab -u "${CRON_USER}" -
else
    log "Menambahkan cron job baru untuk user ${CRON_USER}..."
    (crontab -l -u "${CRON_USER}" 2>/dev/null || true; echo "${CRON_LINE}") \
        | crontab -u "${CRON_USER}" -
fi

log "Verifikasi cron job terpasang..."
if crontab -l -u "${CRON_USER}" 2>/dev/null | grep -qF "${APP_DIR}"; then
    success "✓ Cron job Laravel Scheduler aktif:"
    crontab -l -u "${CRON_USER}" 2>/dev/null | grep "${APP_DIR}" | tee -a "${LOG_FILE}"
else
    error "Gagal memasang cron job!"
fi

# ─────────────────────────────────────────────────────────────────────────────
# 5. OPTIMASI CACHING LARAVEL PRODUKSI
# ─────────────────────────────────────────────────────────────────────────────
header "5. OPTIMASI CACHING LARAVEL PRODUKSI"

cd "${APP_DIR}" || error "Tidak bisa masuk ke ${APP_DIR}"

log "Membersihkan cache lama sebelum optimasi..."
sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" cache:clear     --quiet && success "Cache cleared"
sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" config:clear    --quiet && success "Config cache cleared"
sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" route:clear     --quiet && success "Route cache cleared"
sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" view:clear      --quiet && success "View cache cleared"
sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" event:clear     --quiet 2>/dev/null || true

log "Membangun cache produksi baru..."
sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" config:cache    2>&1 | tee -a "${LOG_FILE}"
success "✓ Config cache: bootstrap/cache/config.php"

sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" route:cache     2>&1 | tee -a "${LOG_FILE}"
success "✓ Route cache: bootstrap/cache/routes-v7.php"

sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" view:cache      2>&1 | tee -a "${LOG_FILE}"
success "✓ View cache: storage/framework/views/"

sudo -u "${APP_USER}" "${PHP_BIN}" "${ARTISAN}" event:cache     2>&1 | tee -a "${LOG_FILE}" || \
    warn "Event cache skip (tidak ada event terdaftar)"

log "Optimasi Composer autoloader..."
sudo -u "${APP_USER}" composer install \
    --optimize-autoloader \
    --no-dev \
    --no-interaction \
    --working-dir="${APP_DIR}" 2>&1 | tee -a "${LOG_FILE}"
success "✓ Composer autoloader optimized"

# ─────────────────────────────────────────────────────────────────────────────
# 6. BUILD FRONTEND ASSETS (Vite/NPM)
# ─────────────────────────────────────────────────────────────────────────────
header "6. BUILD FRONTEND ASSETS"

log "Menginstal npm dependencies (production)..."
npm ci --omit=dev --prefix "${APP_DIR}" 2>&1 | tee -a "${LOG_FILE}" || \
    warn "npm ci gagal, mencoba npm install..."
    npm install --omit=dev --prefix "${APP_DIR}" 2>&1 | tee -a "${LOG_FILE}"

log "Build Vite produksi..."
npm run build --prefix "${APP_DIR}" 2>&1 | tee -a "${LOG_FILE}"
success "✓ Frontend assets berhasil di-build: public/build/"

# ─────────────────────────────────────────────────────────────────────────────
# 7. PHP-FPM RESTART
# ─────────────────────────────────────────────────────────────────────────────
header "7. RESTART PHP-FPM"

log "Restart ${PHP_FPM} untuk memuat konfigurasi baru..."
systemctl restart "${PHP_FPM}" || error "Gagal restart ${PHP_FPM}"
success "✓ ${PHP_FPM} berhasil direstart"

systemctl is-active --quiet "${PHP_FPM}" && \
    success "✓ ${PHP_FPM} berjalan normal" || \
    error "${PHP_FPM} tidak aktif setelah restart"

# ─────────────────────────────────────────────────────────────────────────────
# 8. RINGKASAN & VERIFIKASI AKHIR
# ─────────────────────────────────────────────────────────────────────────────
header "8. VERIFIKASI AKHIR"

log "Status layanan:"
echo ""
printf "  %-25s %s\n" "Layanan" "Status"
printf "  %-25s %s\n" "─────────────────────" "──────"
for svc in nginx "${PHP_FPM}" cron; do
    STATUS=$(systemctl is-active "${svc}" 2>/dev/null || echo "tidak ditemukan")
    if [[ "${STATUS}" == "active" ]]; then
        printf "  %-25s ${GREEN}%s${NC}\n" "${svc}" "● ${STATUS}"
    else
        printf "  %-25s ${RED}%s${NC}\n"   "${svc}" "✗ ${STATUS}"
    fi
done
echo ""

log "Verifikasi file cache Laravel:"
for f in \
    "${APP_DIR}/bootstrap/cache/config.php" \
    "${APP_DIR}/bootstrap/cache/routes-v7.php"; do
    [[ -f "$f" ]] && success "  ✓ $(basename $f)" || warn "  ✗ $(basename $f) tidak ditemukan"
done

log "Menguji konektivitas endpoint produksi..."
HTTP_CODE=$(curl -sSo /dev/null -w "%{http_code}" --max-time 10 \
    "https://flood.bantulkab.go.id/" 2>/dev/null || echo "000")
if [[ "${HTTP_CODE}" == "200" ]]; then
    success "✓ Endpoint utama merespons HTTP 200"
elif [[ "${HTTP_CODE}" == "000" ]]; then
    warn "Tidak bisa menjangkau flood.bantulkab.go.id (DNS/SSL belum aktif?)"
else
    warn "Endpoint merespons HTTP ${HTTP_CODE} — cek log Nginx"
fi

echo ""
echo -e "${BOLD}${GREEN}═══════════════════════════════════════════════════════${NC}"
echo -e "${BOLD}${GREEN}  DEPLOYMENT SELESAI — Bantul Flood Intelligence       ${NC}"
echo -e "${BOLD}${GREEN}═══════════════════════════════════════════════════════${NC}"
echo -e "  Log lengkap : ${LOG_FILE}"
echo -e "  URL Produksi: https://flood.bantulkab.go.id"
echo -e "  API Health  : https://flood.bantulkab.go.id/api/dashboard"
echo -e "  Nginx log   : /var/log/nginx/bantul_flood_access.log"
echo -e "  PHP log     : /var/log/nginx/bantul_flood_error.log"
echo ""
