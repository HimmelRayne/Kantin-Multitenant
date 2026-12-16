# Deployment

Panduan memindahkan sistem dari laptop pengembang ke operasional kantin. Ada dua pilihan:

| | **A. Server Linux + domain HTTPS** (disarankan) | **B. Komputer Windows di jaringan kantin** |
|---|---|---|
| Cocok untuk | Operasional sungguhan, uji lapangan | Uji coba internal / demo tanpa domain |
| Web Push ke HP | ✅ (butuh HTTPS) | ❌ (HTTP biasa; halaman status & layar antrean tetap jalan) |
| Webhook Midtrans | ✅ langsung | ⚠️ tidak sampai; pembayaran tetap terkonfirmasi lewat tombol "cek status" dan rekonsiliasi tiap menit |
| Kamera HP membuka QR | ✅ | ✅ (selama HP di Wi-Fi yang sama) |

Aplikasi desktop (pengelola & staf) dipasang di komputer masing-masing dengan **installer Windows** (bagian 3) dan cukup diarahkan ke alamat server.

---

## A. Server Linux (Ubuntu 24.04) dengan domain HTTPS

Spesifikasi awal yang cukup untuk 8 tenant / ±200 pesanan per jam: 2 vCPU, 2–4 GB RAM, 20 GB SSD. Satu domain, mis. `kantin.kampus.ac.id`, dengan rekaman DNS A ke IP server.

### 1. Paket sistem

```bash
sudo apt update
sudo apt install -y nginx mysql-server supervisor unzip git curl \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gmp php8.3-bcmath php8.3-intl
# Composer
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
# Node.js 22 LTS (untuk build web pelanggan)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
# Sertifikat HTTPS
sudo apt install -y certbot python3-certbot-nginx
```

### 2. Database

```sql
-- sudo mysql
CREATE DATABASE kantin_multitenant CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kantin'@'localhost' IDENTIFIED BY '<kata-sandi-kuat>';
GRANT ALL PRIVILEGES ON kantin_multitenant.* TO 'kantin'@'localhost';
FLUSH PRIVILEGES;
```

### 3. File proyek & konfigurasi

```bash
sudo mkdir -p /var/www/kantin && sudo chown $USER:www-data /var/www/kantin
# salin isi folder proyek (backend, customer-web, scripts, deploy, …) ke /var/www/kantin
cd /var/www/kantin
bash scripts/setup-backend.sh                       # kerangka Laravel + Sanctum, Reverb, Web Push, kunci VAPID
cp backend/.env.production.example backend/.env    # lalu isi semua <...>
cd backend && php artisan key:generate && php artisan reverb:install --no-interaction && php artisan kantin:vapid && cd ..
cp customer-web/.env.production.example customer-web/.env.production   # isi domain
```

Isi penting di `backend/.env` (lihat komentar di `.env.production.example`):

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` dan `KANTIN_CUSTOMER_URL` = `https://<domain>`
- `REVERB_HOST=<domain>`, `REVERB_PORT=443`, `REVERB_SCHEME=https` (alamat untuk klien, lewat Nginx), sedangkan server Reverb sendiri mendengar `127.0.0.1:8080`
- `PAYMENT_PROVIDER=midtrans` + server key (global atau per tenant dari desktop); `MIDTRANS_PRODUCTION=true` hanya saat siap menerima **uang nyata**
- `SEED_DEFAULT_PASSWORD` = kata sandi awal akun `pengelola`

### 4. Pasang & bangun

```bash
sudo APP_DIR=/var/www/kantin bash deploy/deploy.sh     # composer --no-dev, migrate, optimize, build web pelanggan
cd backend && php artisan db:seed --force && cd ..     # sekali: membuat akun "pengelola" (tanpa data contoh)
```

### 5. Nginx, HTTPS, proses latar, cron

```bash
sudo cp deploy/nginx/kantin.conf /etc/nginx/sites-available/kantin.conf   # ganti domain & path
sudo ln -s /etc/nginx/sites-available/kantin.conf /etc/nginx/sites-enabled/
sudo certbot --nginx -d kantin.kampus.ac.id
sudo nginx -t && sudo systemctl reload nginx

sudo cp deploy/supervisor/kantin.conf /etc/supervisor/conf.d/kantin.conf
sudo supervisorctl reread && sudo supervisorctl update        # Reverb + 2 queue worker

sudo cp deploy/cron/kantin /etc/cron.d/kantin                 # penjadwal tiap menit + cadangan DB harian
sudo chmod +x /var/www/kantin/deploy/backup-db.sh
```

Satu domain melayani semuanya: `/` web pelanggan, `/antrean` layar antrean, `/api/…` REST API, `/app` dan `/apps` WebSocket Reverb.

### 6. Periksa

```bash
cd /var/www/kantin/backend
php artisan kantin:cek-kesiapan          # semua baris harus OK (PERINGATAN boleh, GAGAL tidak)
curl https://kantin.kampus.ac.id/api/v1/health
curl https://kantin.kampus.ac.id/api/v1/public/config   # realtime.scheme harus "https", port 443
php artisan kantin:ganti-sandi pengelola                 # ganti kata sandi awal
```

Midtrans → Settings → Payment → **Notification URL**: `https://kantin.kampus.ac.id/api/v1/webhooks/payments/midtrans`.

### 7. Pembaruan versi

Salin file proyek baru ke server (jangan menimpa `backend/.env` dan `customer-web/.env.production`), lalu `sudo APP_DIR=/var/www/kantin bash deploy/deploy.sh`. Skrip memasang mode pemeliharaan selama migrasi, membangun ulang web pelanggan, dan me-restart Reverb serta worker.

### 8. Operasional

| Hal | Lokasi / perintah |
|---|---|
| Log aplikasi | `backend/storage/logs/laravel-YYYY-MM-DD.log` (disimpan 60 hari) |
| Log WebSocket / antrean | `backend/storage/logs/reverb.log`, `queue.log` |
| Status proses | `sudo supervisorctl status` |
| Cadangan database | `/var/backups/kantin/kantin-*.sql.gz` (harian 01.30, simpan 30 hari) |
| Pulihkan cadangan | `gunzip -c kantin-YYYYMMDD-HHMM.sql.gz \| mysql -u kantin -p kantin_multitenant` |
| Arsip laporan harian | otomatis 00.15; manual: `php artisan kantin:rekap-harian --dari=2026-12-01 --sampai=2026-12-31` |
| Pembayaran macet | desktop → Pembayaran → "Cek status ke penyedia", atau `php artisan kantin:sinkron-pembayaran` |
| Lupa kata sandi pengelola | `php artisan kantin:ganti-sandi pengelola` |
| Pindah ke penyedia cloud lain | salin file + dump database; tidak ada ketergantungan layanan cloud tertentu |

---

## B. Komputer Windows di jaringan kantin (tanpa domain)

1. Siapkan satu PC/laptop server dengan IP tetap di Wi-Fi kantin (atur DHCP reservation di router), mis. `192.168.1.10`.
2. Pasang PHP 8.3, Composer, MySQL (Laragon paling mudah), Node.js 22.
3. Ikuti README bagian *Menjalankan aplikasi* (setup-backend, migrate --seed, test).
4. `backend/.env`: `REVERB_HOST=192.168.1.10`, `KANTIN_CUSTOMER_URL=http://192.168.1.10:5174`.
5. Web pelanggan versi build (lebih ringan dari mode dev):
   ```powershell
   cd customer-web
   "VITE_API_URL=http://192.168.1.10:8000/api/v1" | Out-File -Encoding utf8 .env.production
   npm ci; npm run build
   npx vite preview --host --port 5174 --strictPort
   ```
6. Backend: `scripts\run-backend.ps1 -Lan` (4 jendela: API, WebSocket, antrean, penjadwal) — biarkan terbuka selama jam operasional.
7. Firewall Windows: izinkan port 8000, 8080, 5174 untuk jaringan *Private*.
8. `php artisan kantin:cek-kesiapan` → baris HTTPS dan Web Push akan berstatus PERINGATAN (wajar untuk opsi B).

`php artisan serve` cukup untuk uji coba kecil; untuk pemakaian harian sebaiknya beralih ke opsi A.

---

## Installer aplikasi desktop (Windows)

Dibangun sekali di komputer Windows mana pun, hasilnya dibagikan ke komputer pengelola dan staf tenant.

```powershell
# Prasyarat: Python 3.10+ (python.org) dan Inno Setup 6.3+ (https://jrsoftware.org/isdl.php)
cd desktop-tkinter
powershell -ExecutionPolicy Bypass -File packaging\build-windows.ps1
```

Skrip menjalankan pengujian, membangun `dist\KantinAdmin\KantinAdmin.exe` (PyInstaller, Python & Tkinter ikut dibundel — komputer tujuan **tidak perlu** memasang Python), lalu membuat `dist\installer\KantinAdmin-Setup-1.0.0.exe`.

Installer:

- menanyakan **alamat server** (mis. `https://kantin.kampus.ac.id/api/v1`) dan menulisnya ke `config.ini` di folder program;
- membuat ikon Start Menu & Desktop, dan opsi **jalankan otomatis saat Windows menyala** (disarankan untuk komputer staf tenant);
- dapat dijalankan ulang untuk memperbarui versi; alamat server sebelumnya diingat.

Setelah terpasang, alamat server bisa diubah dari halaman login → **Pengaturan server** (disimpan per pengguna di `%APPDATA%\KantinAdmin\config.ini`). Log aplikasi: `%APPDATA%\KantinAdmin\kantin-admin.log`.

> Windows SmartScreen dapat memperingatkan installer yang belum ditandatangani secara digital. Untuk distribusi luas, tanda tangani `KantinAdmin.exe` dan installer dengan sertifikat *code signing* milik institusi.

---

## Daftar periksa go-live

- [ ] `php artisan kantin:cek-kesiapan` tanpa GAGAL
- [ ] `php artisan test` lulus di server staging
- [ ] Uji beban `loadtest/jam-puncak.k6.js` ke staging memenuhi ambang (lihat `docs/PENGUJIAN.md`)
- [ ] Data tenant, menu, harga, dan meja asli sudah dimasukkan (bukan DATA CONTOH)
- [ ] Setiap tenant: akun staf dibuat, merchant QRIS aktif, server key diisi, satu transaksi nyata bernominal kecil berhasil dan masuk ke rekening tenant
- [ ] QR katalog & QR meja dicetak dari desktop (Meja & QR → Cetak semua QR) dan ditempel
- [ ] Layar antrean `https://<domain>/antrean` terpasang di monitor area makan (browser layar penuh, F11)
- [ ] Komputer/tablet staf: Kantin Admin terpasang, opsi jalankan otomatis aktif, notifikasi bunyi terdengar
- [ ] Kata sandi `pengelola` diganti; cadangan database harian terbentuk di `/var/backups/kantin`
- [ ] Notification URL Midtrans terisi dan `MIDTRANS_PRODUCTION=true`
