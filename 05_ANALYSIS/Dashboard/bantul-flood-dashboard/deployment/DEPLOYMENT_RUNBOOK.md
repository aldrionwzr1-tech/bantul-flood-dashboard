# Deployment Runbook — Bantul Flood Intelligence
**Versi 1.1.0** · Diskominfo Kabupaten Bantul  
Laravel 11 + Vue 3 + Vite + Nginx + PHP 8.3-FPM · Ubuntu 22.04 LTS

---

## Struktur Berkas Deployment

```
deployment/
├── nginx-bantul-flood.conf       ← Konfigurasi Nginx (HTTPS + Gzip + Security Headers)
├── deploy-production.sh          ← Shell script deployment otomatis (PILIHAN 1)
├── deploy.yml                    ← Ansible Playbook deployment otomatis (PILIHAN 2)
├── .env.production.example       ← Template environment produksi (salin & isi)
├── DEPLOYMENT_RUNBOOK.md         ← Dokumen ini
└── inventory/
    └── hosts.ini                 ← Inventory Ansible (edit IP & SSH user)
```

---

## PRASYARAT (Lakukan Sebelum Deployment)

### 1. Konfigurasi .env Produksi

```bash
# Di server produksi:
cp /var/www/bantul-flood-dashboard/deployment/.env.production.example \
   /var/www/bantul-flood-dashboard/.env

# Edit dan isi semua nilai yang diperlukan:
nano /var/www/bantul-flood-dashboard/.env
# WAJIB diisi: APP_KEY (generate dulu), APP_DEBUG=false, APP_ENV=production
```

**Generate APP_KEY:**
```bash
php8.3 artisan key:generate --show
# Salin hasilnya ke APP_KEY= di .env
```

### 2. SSL/TLS via Let's Encrypt (Lakukan SEBELUM deployment jika domain belum memiliki SSL)

```bash
# Install Certbot
apt install certbot python3-certbot-nginx -y

# Sementara gunakan konfigurasi HTTP (port 80) untuk ACME challenge:
# Pastikan Nginx hanya melayani port 80 dulu, kemudian jalankan:
certbot --nginx -d flood.bantulkab.go.id \
    --email <EMAIL_IT_DISKOMINFO> --agree-tos

# Setelah sertifikat diterbitkan, lanjutkan ke deployment
```

> **Catatan:** Sertifikat Let's Encrypt memerlukan domain publik yang dapat dijangkau dari internet. Konfirmasi ke tim IT Diskominfo apakah `flood.bantulkab.go.id` sudah mengarah ke IP server sebelum menjalankan certbot.

---

## PILIHAN 1: Shell Script (Rekomendasi untuk server tunggal)

### Langkah Eksekusi via SSH

```bash
# 1. Upload kode ke server (dari mesin Windows via SCP)
scp -r "D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard" \
    <SSH_USER>@<IP_SERVER>:/var/www/bantul-flood-dashboard

# 2. SSH ke server
ssh <SSH_USER>@<IP_SERVER>

# 3. Konfigurasi .env (wajib sebelum script)
cp /var/www/bantul-flood-dashboard/deployment/.env.production.example \
   /var/www/bantul-flood-dashboard/.env
nano /var/www/bantul-flood-dashboard/.env

# 4. Jalankan script sebagai root
sudo bash /var/www/bantul-flood-dashboard/deployment/deploy-production.sh
```

> Script menulis log ke `/var/log/bantul-flood-deploy-YYYYMMDD_HHMMSS.log`  
> Script meminta konfirmasi sebelum menjalankan migrasi database.

**Urutan langkah yang dijalankan script:**

| # | Langkah | Keterangan |
|---|---------|------------|
| 0 | Pre-flight checks | Validasi dependensi, .env, APP_DEBUG, APP_KEY |
| 1 | Konfigurasi Nginx | Salin conf + symlink + validasi sintaks + reload |
| 2 | Hak akses direktori | chown www-data, chmod 775 storage/, 600 .env |
| 3 | Cron job Scheduler | Pasang/perbarui `* * * * * artisan schedule:run` |
| 4 | Composer install | `--no-dev --optimize-autoloader` |
| 5 | Build frontend | `npm ci --omit=dev` + `npm run build` |
| 6 | Migrasi database | `--pretend` dulu, lanjut hanya jika operator konfirmasi |
| 7 | Optimasi cache | config:cache, route:cache, view:cache |
| 8 | Restart PHP-FPM | `systemctl restart php8.3-fpm` |
| 9 | Health check | Verifikasi Gzip + HTTP code /api/dashboard |
| 10 | Verifikasi akhir | Status layanan + file cache + halaman utama |

---

## PILIHAN 2: Ansible Playbook (Rekomendasi untuk tim/CI-CD)

### Prasyarat

```bash
# Di mesin Anda (Windows WSL atau Linux)
pip install ansible
ansible-galaxy collection install community.general
```

### Konfigurasi Inventory

Edit `deployment/inventory/hosts.ini`:
```ini
[flood_server]
flood.bantulkab.go.id ansible_host=<IP_SERVER_DISKOMINFO> ansible_user=<SSH_USER>

[flood_server:vars]
ansible_ssh_private_key_file=~/.ssh/id_rsa
ansible_python_interpreter=/usr/bin/python3
```

### Eksekusi Playbook (tanpa migrasi — default aman)

```bash
cd "D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard"

ansible-playbook \
  -i deployment/inventory/hosts.ini \
  deployment/deploy.yml \
  --ask-become-pass
```

### Eksekusi dengan Migrasi Database (gunakan hanya jika diperlukan)

```bash
ansible-playbook \
  -i deployment/inventory/hosts.ini \
  deployment/deploy.yml \
  --ask-become-pass \
  -e "run_migration=true"
```

### Override URL health check (jika domain belum aktif, gunakan IP langsung)

```bash
ansible-playbook \
  -i deployment/inventory/hosts.ini \
  deployment/deploy.yml \
  --ask-become-pass \
  -e "api_health_url=http://127.0.0.1/api/dashboard"
```

---

## Penjelasan Konfigurasi Nginx

| Item | Nilai |
|------|-------|
| Config source | `deployment/nginx-bantul-flood.conf` |
| Config target | `/etc/nginx/sites-available/flood.bantulkab.go.id` |
| Symlink | `/etc/nginx/sites-enabled/flood.bantulkab.go.id` |
| Document root | `/var/www/bantul-flood-dashboard/public` |
| PHP-FPM socket | `/var/run/php/php8.3-fpm.sock` |

**Fitur konfigurasi Nginx yang diterapkan:**
- HTTP → HTTPS redirect (port 80 → 443)
- HTTPS dengan SSL/TLS via Let's Encrypt + HSTS preload
- Gzip kompresi level 6 untuk JSON, GeoJSON, CSS, JS, SVG, Font
- **Content-Security-Policy** (disesuaikan untuk koneksi ke GeoServer)
- Security headers: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, dll.
- Security headers **diulang di setiap child location block** (perilaku bawaan Nginx)
- Cache assets statis: 1 tahun untuk `/build/` (Vite fingerprinted + immutable)
- Cache GeoJSON layers: 1 jam (`/api/geospatial/layers/`)
- No-cache untuk `/api/dashboard` (data diperbarui tiap menit via scheduler)
- Blokir akses ke hidden files (`.env`, `.git`, `.htaccess`)

---

## Hak Akses Direktori

| Path | Mode | Owner |
|------|------|-------|
| `/var/www/bantul-flood-dashboard` | `755` | `www-data:www-data` |
| `storage/` (rekursif) | `775` | `www-data:www-data` |
| `bootstrap/cache/` (rekursif) | `775` | `www-data:www-data` |
| `.env` | `600` | `www-data:www-data` |
| File PHP/kode | `644` | `www-data:www-data` |

```bash
# Verifikasi manual
stat -c "%a %U %G %n" /var/www/bantul-flood-dashboard/storage
stat -c "%a %U %G %n" /var/www/bantul-flood-dashboard/.env
```

---

## Cron Job Laravel Scheduler

```bash
# Verifikasi cron terpasang untuk www-data
sudo crontab -l -u www-data

# Output yang diharapkan:
# * * * * * cd /var/www/bantul-flood-dashboard && php8.3 artisan schedule:run >> /dev/null 2>&1

# Test manual scheduler
sudo -u www-data php8.3 /var/www/bantul-flood-dashboard/artisan schedule:run -v
```

---

## Verifikasi Setelah Deployment

### Cek status layanan
```bash
systemctl status nginx php8.3-fpm cron
```

### Cek Gzip aktif
```bash
curl -I -H "Accept-Encoding: gzip" https://flood.bantulkab.go.id/api/dashboard
# Expected: Content-Encoding: gzip

# Ukur ukuran response (target < 400 KB):
curl -s -H "Accept-Encoding: gzip" https://flood.bantulkab.go.id/api/dashboard \
  -o /tmp/api_compressed.bin && ls -lh /tmp/api_compressed.bin
```

### Cek security headers
```bash
curl -I https://flood.bantulkab.go.id | grep -E "X-Frame|Strict-Transport|Content-Security|X-Content"
```

### Cek file cache Laravel
```bash
ls -lh /var/www/bantul-flood-dashboard/bootstrap/cache/
# Harus ada: config.php, routes-v7.php
```

### Cek log Laravel
```bash
tail -f /var/www/bantul-flood-dashboard/storage/logs/laravel.log
```

### Cek koneksi GeoServer WFS
```bash
curl -sS "https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&version=1.0.0&request=GetCapabilities" \
  | head -c 500
```

---

## ROLLBACK PROSEDUR

### Rollback konfigurasi Nginx
```bash
# Cek backup yang tersedia (dibuat otomatis oleh deploy script)
ls /etc/nginx/sites-available/flood.bantulkab.go.id.bak.*

# Pulihkan backup terakhir:
cp /etc/nginx/sites-available/flood.bantulkab.go.id.bak.<TIMESTAMP> \
   /etc/nginx/sites-available/flood.bantulkab.go.id
nginx -t && systemctl reload nginx
```

### Rollback kode aplikasi (via Git)
```bash
# Cek riwayat commit
cd /var/www/bantul-flood-dashboard
git log --oneline -10

# Rollback ke commit sebelumnya (HATI-HATI — jangan --hard tanpa backup)
git stash                         # simpan perubahan lokal jika ada
git checkout <COMMIT_HASH>        # atau: git revert HEAD

# Rebuild setelah rollback
composer install --no-dev --optimize-autoloader
npm ci --omit=dev && npm run build
php8.3 artisan config:cache && php8.3 artisan route:cache
systemctl restart php8.3-fpm
```

### Rollback database (jika migrasi dijalankan)
```bash
# Lihat status migrasi
php8.3 artisan migrate:status

# Rollback migrasi terakhir (HATI-HATI — bisa kehilangan data)
php8.3 artisan migrate:rollback

# Untuk dashboard ini yang read-only, migrasi seharusnya minimal
```

---

## Brotli Compression (Opsional)

```bash
# Cek apakah modul tersedia
nginx -V 2>&1 | grep brotli

# Jika tersedia, edit deployment/nginx-bantul-flood.conf:
# Hapus tanda komentar (#) pada blok brotli
# Kemudian:
nginx -t && systemctl reload nginx

# Verifikasi
curl -I -H "Accept-Encoding: br" https://flood.bantulkab.go.id/api/dashboard
# Expected: Content-Encoding: br
```

---

## Troubleshooting

```bash
# Log Nginx real-time
tail -f /var/log/nginx/bantul_flood_access.log
tail -f /var/log/nginx/bantul_flood_error.log

# Log PHP-FPM
tail -f /var/log/php8.3-fpm.log

# Log Laravel
tail -f /var/www/bantul-flood-dashboard/storage/logs/laravel.log

# Log sinkronisasi Satu Data
tail -f /var/www/bantul-flood-dashboard/storage/logs/satu_data_sync.log

# Cek PHP-FPM socket
ls -la /var/run/php/php8.3-fpm.sock

# Test PHP
sudo -u www-data php8.3 -r "echo 'PHP OK';"

# Test koneksi database (PostgreSQL/PostGIS)
sudo -u www-data php8.3 artisan tinker --execute="echo DB::connection()->getPdo() ? 'DB OK' : 'FAIL';"
```

---

## Checklist Deployment Manual

### Persiapan
- [ ] Kode sumber tersalin ke `/var/www/bantul-flood-dashboard/`
- [ ] `.env` dikonfigurasi dari `deployment/.env.production.example`
- [ ] `APP_KEY` diisi (bukan kosong)
- [ ] `APP_DEBUG=false` dan `APP_ENV=production` dikonfirmasi di `.env`
- [ ] `APP_URL=https://flood.bantulkab.go.id` sesuai
- [ ] SSL/TLS sudah dikonfigurasi via Let's Encrypt
- [ ] DNS `flood.bantulkab.go.id` mengarah ke IP server yang benar

### Eksekusi
- [ ] `deploy-production.sh` dijalankan sebagai root (atau Ansible playbook)
- [ ] Tidak ada error selama proses deployment
- [ ] Migrasi database dijalankan/dilewati sesuai keputusan operator

### Verifikasi
- [ ] `nginx -t` mengembalikan "syntax is ok"
- [ ] `systemctl is-active nginx php8.3-fpm` mengembalikan "active"
- [ ] `curl -I https://flood.bantulkab.go.id/api/dashboard` merespons HTTP 200
- [ ] `Content-Encoding: gzip` ada di response header
- [ ] Ukuran response API < 400 KB
- [ ] `crontab -l -u www-data` menampilkan scheduler `schedule:run`
- [ ] `ls bootstrap/cache/` menampilkan `config.php` dan `routes-v7.php`
- [ ] Dashboard dapat diakses di `https://flood.bantulkab.go.id`
- [ ] Security headers ada: `Strict-Transport-Security`, `X-Frame-Options`, `Content-Security-Policy`
- [ ] Log Laravel tidak menampilkan error kritis

---

## Konfigurasi yang Masih Memerlukan Data Resmi dari Diskominfo

| Item | Keterangan |
|------|------------|
| `<IP_SERVER_DISKOMINFO>` | IP server produksi — isi di `inventory/hosts.ini` |
| `<SSH_USER>` | Username SSH server — isi di `inventory/hosts.ini` |
| `<EMAIL_IT_DISKOMINFO>` | Email untuk sertifikat Let's Encrypt |
| `APP_KEY` | Generate via `php artisan key:generate --show` di server |
| `DB_*` jika pakai MySQL | Host, nama database, username, password dari DBA |
| `BANTUL_ALERT_TELEGRAM_BOT_TOKEN` | Token Telegram Bot jika ingin alert sinkronisasi |
| `BANTUL_ALERT_TELEGRAM_CHAT_ID` | Chat ID Telegram tujuan alert |
| `BANTUL_ALERT_WEBHOOK_URL` | Webhook URL Slack/Teams jika diperlukan |
| `MAIL_HOST / MAIL_USERNAME` | Konfigurasi SMTP server email Diskominfo |
| Domain SSL | Konfirmasi apakah `flood.bantulkab.go.id` sudah aktif |
