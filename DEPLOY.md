# Panduan Deploy Produksi — TapReview (Desadroid)

## 1. Persiapan Server
- **PHP:** 8.0+ (direkomendasikan 8.2 / 8.3) dengan ekstensi `pdo_mysql`, `curl`, `mbstring`, `openssl`, `json`.
- **Database:** MySQL 5.7+ / MariaDB 10.3+.
- **Web Server:** Apache (`.htaccess` siap pakai) atau Nginx (lihat `nginx.conf.example`).
- **SSL/HTTPS:** Wajib aktif (Let's Encrypt / Cloudflare).

## 2. Konfigurasi `.env` Produksi
Salin `.env.example` menjadi `.env` di server, lalu pastikan:
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domainkamu.com
APP_TIMEZONE=Asia/Jakarta
TRUSTED_PROXY=false          # Set true jika di belakang Cloudflare / reverse proxy
SESSION_IDLE_MINUTES=120

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=nama_db_hosting
DB_USER=user_db_hosting
DB_PASS=password_kuat_db

ADMIN_INIT_NAME="Super Admin"
ADMIN_INIT_EMAIL="admin@domainkamu.com"
ADMIN_INIT_PASSWORD="GantiPasswordKuat123!"

APP_SECRET="hasil-random-bytes-hex-minimal-32-karakter"

GOOGLE_PLACES_API_KEY="AIza..."
PLACES_REGION_CODES="id"
PLACES_LANGUAGE_CODE="id"
PLACES_DAILY_LIMIT=250
```
Generate `APP_SECRET` aman lewat CLI:
```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

## 3. Database & Izin Folder
1. Buat database kosong di cPanel / MySQL.
2. Import `database/schema.sql` lewat phpMyAdmin/CLI (atau biarkan auto-migrate berjalan sekali saat pertama kali diakses; penanda versi tersimpan di `database/.migrated`).
3. Pastikan folder `logs/` dan `database/` dapat ditulisi PHP (`chmod 755 logs database`).

## 4. Pengamanan Google Places API (Google Cloud Console)
- Aktifkan hanya **Places API (New)**.
- **Application restriction:** batasi ke **IP server produksi**.
- **Quotas:** pasang batas harian (mis. 300 req/hari).
- **Billing:** aktifkan **Budget Alert** (mis. \$1 / \$5).

## 5. Verifikasi Setelah Deploy
1. **Health check:** buka `https://domainkamu.com/health` → pastikan HTTP `200` dengan `{"status":"ok","db":"up","logs":"writable"}`.
2. **Blokir file sensitif:** buka `https://domainkamu.com/.env` dan `https://domainkamu.com/logs/app.log` → pastikan HTTP `403`.
3. **Login Admin:** `https://domainkamu.com/admin/login` → langsung ganti password default.
4. **Tes 1 kartu end-to-end:** buat 1 kartu → cek `/r/{CODE}` (HTTP `302` untuk Direct, Mini Hub untuk Hub) → cek `/r/{CODE}?s=qr` terpisah di statistik → cek `/manage/login` terpisah dari `/admin`.
5. **Baru produksi fisik:** setelah domain HTTPS stabil, barulah tulis URL ke chip NFC (NTAG213, lalu *Lock tag*) dan cetak kartu QR.

## 6. Backup Rutin (VPS/Cron)
```bash
mysqldump -u USER_DB -p NAMA_DB | gzip > /backup/tapreview-$(date +%F).sql.gz
```
Simpan arsip log otomatis sudah diatur oleh `Logger` (rotasi 5 MB, simpan maks 2 arsip `app.log.1` & `app.log.2`).
