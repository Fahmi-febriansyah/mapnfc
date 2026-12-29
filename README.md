# TapReview — Platform Kartu NFC & QR Google Review (Tahap Panel Admin)

Sistem backend & panel admin untuk produksi massal kartu **NFC + QR Code** Google Review (URL pendek `/r/{CODE}` & `/r/{CODE}?s=qr`), export CSV produksi, generator QR Code vektor SVG/PNG & print sheet A4, serta integrasi proxy **Google Places API (New)** dengan proteksi anti-boros.

> **Status Tahap:** Saat ini **Panel Admin** sudah lengkap & siap dipakai. Modul sisi pelanggan (`/r/{code}`, `/activate/{code}`, Mini Hub, `/manage`, GoWA & Cron laporan bulanan) akan dibangun pada tahap terpisah.

## 1. Menjalankan di Lokal (XAMPP)
1. Nyalakan **Apache** dan **MySQL** di XAMPP Control Panel.
2. Pastikan file `.env` sudah ada (salin dari `.env.example` bila belum) dan sesuaikan kredensial DB (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
3. Database (`google_review_card`), 9 tabel dari `database/schema.sql`, serta akun admin awal (`ADMIN_INIT_EMAIL` & `ADMIN_INIT_PASSWORD`) akan **otomatis dibuat (auto-migrate)** saat pertama kali halaman admin dibuka. Anda juga bisa mengimport manual `database/schema.sql` lewat phpMyAdmin.
4. Buka di browser:
   - `http://localhost/desadroid/google%20riview%20card/admin`
   - Login default lokal (segera ganti setelah masuk): lihat `ADMIN_INIT_EMAIL` dan `ADMIN_INIT_PASSWORD` di `.env`.

## 2. Integrasi Google Places API (New) Anti-Boros
1. Buka Google Cloud Console → aktifkan **Places API (New)**.
2. Buat API Key lalu atur:
   - **API Restrictions:** hanya izinkan *Places API (New)*.
   - **Application Restrictions:** batasi ke IP server (saat produksi).
   - **Quotas & System Limits:** pasang batas harian (mis. 300 request/hari).
   - **Billing → Budgets & alerts:** buat Budget Alert (mis. \$1 / \$5).
3. Isi key ke `.env` pada baris `GOOGLE_PLACES_API_KEY=...` (jangan pernah di-commit ke Git).
4. Proteksi bawaan di kode (`/api/places-search.php` + `app/Core/PlacesService.php`):
   - Bukan endpoint publik (wajib login + Same-Origin + CSRF token).
   - Hard cap harian global (`PLACES_DAILY_LIMIT`) & rate-limit per IP menit/jam.
   - Cache lokal di tabel `places_cache` (default 24 jam).
   - Debounce 420 ms, minimal 3 huruf, `AbortController`, tolak input spam.
   - FieldMask ketat (hanya `placeId`, `text`, `structuredFormat` — tanpa field Pro).
   - Jika API key kosong, error, atau limit harian penuh → otomatis fallback ke **input link Google Review manual** dengan validasi allowlist domain resmi Google.

## 3. Alur Produksi Kartu NFC (NTAG213) & QR Code
1. Masuk ke **Batch Produksi** → buat batch baru (`Combo NFC + QR`, `NFC Saja`, atau `QR Saja`).
2. **Segera download CSV produksi** dan/atau buka **Print Sheet QR** (jika ingin menyertakan PIN pada cetak). Setelah sesi dibersihkan, **PIN plaintext tidak disimpan di database** (hanya `pin_hash` bcrypt).
3. **Menulis chip NFC (NTAG213):**
   - Gunakan aplikasi *NFC Tools* (Android/iOS) → *Write* → *Add a record* → *URL/URI*.
   - Masukkan kolom `nfc_url` dari CSV (contoh: `https://domainanda.com/r/AB3K7P9`).
   - Setelah dites terbaca benar, pilih *Lock tag* (*read-only*) agar tidak bisa ditimpa orang lain.
4. **Mencetak QR Code:**
   - Gunakan halaman **Print Sheet** (2/3/4 kolom, A4) atau download **SVG / PNG 1024×1024px** dari halaman detail kartu.
   - QR selalu mengarah ke `qr_url` (`.../r/{CODE}?s=qr`) sehingga statistik **scan QR vs tap NFC** terpisah otomatis.

## 4. Deploy Produksi (cPanel / VPS)
- **cPanel (Apache):** Upload semua file, pastikan `.htaccess` ikut ter-upload, set `APP_ENV=production`, `APP_DEBUG=false`, dan `APP_URL=https://kartu.domainanda.com`.
- **VPS (Nginx):** Lihat contoh konfigurasi di `nginx.conf.example`.
- File sensitif (`.env`, `.sql`, `.log`, `app/`, `database/`, `logs/`) otomatis diblokir dari akses web langsung.

## 5. Catatan Keamanan Penting
- Segera ganti `ADMIN_INIT_PASSWORD`, `APP_SECRET`, dan `CRON_SECRET` di `.env` saat deploy ke server publik.
- Jangan membagikan file `.env` atau CSV yang memuat PIN aktivasi ke saluran publik.
