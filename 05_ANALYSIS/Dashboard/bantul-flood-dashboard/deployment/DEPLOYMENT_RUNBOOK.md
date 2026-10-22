# Deployment Runbook — Bantul Flood Intelligence

> **Diskominfo Kabupaten Bantul** · Laravel 13 + Vue 3 + Nginx + PHP 8.3-FPM · Ubuntu 22.04 LTS

---

## Struktur Berkas Deployment

```
deployment/
├── nginx-bantul-flood.conf      ← Konfigurasi Nginx (HTTPS + Gzip + Security Headers)
├── deploy-production.sh         ← Shell script deployment otomatis (PILIHAN 1)
├── deploy.yml                   ← Ansible Playbook deployment otomatis (PILIHAN 2)
└── inventory/
    └── hosts.ini                ← Inventory Ansible (edit IP & SSH user)
```

---

## PILIHAN 1: Shell Script (Rekomendasi untuk server tunggal)

### Langkah Eksekusi via SSH

```bash
# 1. Upload kode ke server (dari mesin Windows via SCP/rsync)
scp -r "D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard" \
    user@<IP_SERVER>:/var/www/bantul-flood-dashboard

# 2. SSH ke server
ssh user@<IP_SERVER>

# 3. Jalankan script sebagai root
sudo bash /var/www/bantul-flood-dashboard/deployment/deploy-production.sh
```

> Script akan **otomatis** menjalankan semua 8 langkah berikut dan menulis log ke `/var/log/bantul-flood-deploy-YYYYMMDD_HHMMSS.log`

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
flood.bantulkab.go.id ansible_host=<IP_DISKOMINFO> ansible_user=ubuntu

[flood_server:vars]
ansible_ssh_private_key_file=~/.ssh/id_rsa
```

### Eksekusi Playbook

```bash
cd "D:\Proyek Magang Diskominfo\05_ANALYSIS\Dashboard\bantul-flood-dashboard"

ansible-playbook \
  -i deployment/inventory/hosts.ini \
  deployment/deploy.yml \
  --ask-become-pass
```

---

## Penjelasan Tiap Langkah Deployment

### 1. Konfigurasi Nginx

| Item | Nilai |
|------|-------|
| Config source | `deployment/nginx-bantul-flood.conf` |
| Config target | `/etc/nginx/sites-available/flood.bantulkab.go.id` |
| Symlink | `/etc/nginx/sites-enabled/flood.bantulkab.go.id` |
| PHP-FPM socket | `/var/run/php/php8.3-fpm.sock` |

**Fitur konfigurasi Nginx yang diterapkan:**
- HTTP → HTTPS redirect (port 80 → 443)
- HTTPS dengan SSL/TLS via Let's Encrypt
- Gzip kompresi level 6 untuk JSON, GeoJSON, CSS, JS, SVG
- Security headers: `X-Frame-Options`, `HSTS`, `X-XSS-Protection`, dll.
- Cache assets statis: 1 tahun untuk `/build/` (Vite fingerprinted)
- Cache GeoJSON layers: 1 jam (`/api/geospatial/layers/`)
- No-cache untuk `/api/dashboard` (data real-time scheduler)

### 2. Verifikasi Kompresi Gzip

```bash
# Uji manual setelah deployment
curl -I -H "Accept-Encoding: gzip" https://flood.bantulkab.go.id/api/dashboard

# Expected output:
# HTTP/2 200
# Content-Encoding: gzip        ← HARUS ADA
# Content-Type: application/json

# Ukur reduksi payload:
curl -s -H "Accept-Encoding: gzip" https://flood.bantulkab.go.id/api/dashboard \
  -o /tmp/api_compressed.bin && \
  ls -lh /tmp/api_compressed.bin
# Target: < 400 KB (dari baseline ~2,58 MB = reduksi 86%)
```

### 3. Cron Job Laravel Scheduler

```bash
# Verifikasi cron terpasang untuk www-data
sudo crontab -l -u www-data

# Output yang diharapkan:
# * * * * * cd /var/www/bantul-flood-dashboard && php8.3 artisan schedule:run >> /dev/null 2>&1

# Test manual scheduler
sudo -u www-data php8.3 /var/www/bantul-flood-dashboard/artisan schedule:run -v
```

### 4. Hak Akses Direktori

| Direktori | Permission | Owner |
|-----------|-----------|-------|
| `/var/www/bantul-flood-dashboard` | `755` (root), `775` (writable) | `www-data:www-data` |
| `storage/` | `775` | `www-data:www-data` |
| `bootstrap/cache/` | `775` | `www-data:www-data` |
| `.env` | `600` | `www-data:www-data` |

```bash
# Verifikasi manual
stat -c "%a %U %G %n" /var/www/bantul-flood-dashboard/storage
stat -c "%a %U %G %n" /var/www/bantul-flood-dashboard/.env
```

### 5. Laravel Cache Produksi

```bash
# Verifikasi file cache terbentuk
ls -lh /var/www/bantul-flood-dashboard/bootstrap/cache/
# Harus ada: config.php, routes-v7.php

ls -lh /var/www/bantul-flood-dashboard/storage/framework/views/
# Harus ada: file *.php (compiled Blade views)
```

---

## SSL/TLS — Let's Encrypt (Certbot)

> **Lakukan SEBELUM menjalankan deployment jika domain belum memiliki SSL:**

```bash
# Install Certbot
apt install certbot python3-certbot-nginx -y

# Sementara gunakan konfigurasi HTTP (port 80 saja) untuk challenge
# Jalankan certbot:
certbot --nginx -d flood.bantulkab.go.id --email it@bantulkab.go.id --agree-tos

# Setelah SSL diterbitkan, jalankan deploy script
sudo bash /var/www/bantul-flood-dashboard/deployment/deploy-production.sh
```

---

## Brotli Compression (Opsional — Peningkatan Lebih Lanjut)

Jika server mendukung modul `ngx_brotli`, aktifkan di Nginx:

```bash
# Cek apakah modul tersedia
nginx -V 2>&1 | grep brotli

# Jika tersedia, edit deployment/nginx-bantul-flood.conf:
# Hapus tanda komentar (#) pada blok:
# brotli on;
# brotli_comp_level 6;
# brotli_static on;
# brotli_types ...

# Kemudian reload Nginx
sudo systemctl reload nginx

# Verifikasi
curl -I -H "Accept-Encoding: br" https://flood.bantulkab.go.id/api/dashboard
# Expected: Content-Encoding: br
```

---

## Monitoring & Troubleshooting

```bash
# Cek log Nginx real-time
tail -f /var/log/nginx/bantul_flood_access.log
tail -f /var/log/nginx/bantul_flood_error.log

# Cek log Laravel
tail -f /var/www/bantul-flood-dashboard/storage/logs/laravel.log

# Cek status layanan
systemctl status nginx php8.3-fpm cron

# Test PHP-FPM
sudo -u www-data php8.3 -r "echo 'PHP OK';"

# Cek koneksi GeoServer WFS
curl -sS "https://geoportal.bantulkab.go.id/geoserver/wfs?..." | head -c 200
```

---

## Checklist Deployment

- [ ] Kode sumber tersalin ke `/var/www/bantul-flood-dashboard/`
- [ ] File `.env` dikonfigurasi untuk produksi (`APP_ENV=production`, `APP_DEBUG=false`)
- [ ] SSL/TLS sudah dikonfigurasi via Let's Encrypt
- [ ] `deploy-production.sh` dijalankan sebagai root
- [ ] `nginx -t` mengembalikan "syntax is ok"
- [ ] `curl -I -H "Accept-Encoding: gzip" https://flood.bantulkab.go.id/api/dashboard` menampilkan `Content-Encoding: gzip`
- [ ] Ukuran response API < 400 KB
- [ ] `crontab -l -u www-data` menampilkan scheduler
- [ ] `ls bootstrap/cache/` menampilkan `config.php` dan `routes-v7.php`
- [ ] Dashboard dapat diakses di `https://flood.bantulkab.go.id`
