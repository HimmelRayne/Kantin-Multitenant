# Sistem Informasi Kantin Multi-Tenant

Pemesanan berbasis QR-Table dan notifikasi mandiri (self-pickup) untuk kantin kampus dengan 8 tenant.

| Aplikasi | Folder | Teknologi | Pengguna |
|---|---|---|---|
| Backend REST API + WebSocket | `backend/` | Laravel 13, MySQL, Sanctum, Reverb | – |
| Aplikasi desktop admin | `desktop-tkinter/` | **Python 3.10+ + Tkinter** | Pengelola kantin, staf tenant |
| Web pelanggan + layar antrean | `customer-web/` | React, Vite, Tailwind (mobile-first) | Pelanggan (tanpa akun), TV antrean |

Dokumentasi: [Panduan pengguna](docs/PANDUAN-PENGGUNA.md) · [Deployment](docs/DEPLOYMENT.md) · [Pengujian](docs/PENGUJIAN.md) · [Arsitektur](docs/ARSITEKTUR.md) · [Database](docs/DATABASE.md) · [API](docs/API.md) · [Desktop](desktop-tkinter/README.md)

**Versi 1.0.0 — seluruh tahap selesai.**
## Prasyarat

- **PHP 8.3+** dengan ekstensi `pdo_mysql`, `mbstring`, `openssl`, `curl`, `sqlite3` (untuk tes). Di Windows paling mudah lewat [Laragon](https://laragon.org) atau XAMPP versi PHP 8.3+.
- **Composer 2**, **MySQL 8** (atau MariaDB 10.6+)
- **Node.js 22 LTS** (minimal 20.19) — untuk web pelanggan
- **Python 3.10+** dari python.org — untuk aplikasi desktop (centang *Add python.exe to PATH*; Tkinter ikut terpasang)

## Menjalankan aplikasi

### 1. Backend

Folder `backend/` hanya berisi file milik proyek. Skrip setup mengunduh kerangka Laravel 13 resmi, menggabungkannya **tanpa menimpa** file proyek, memasang Sanctum + Reverb + Web Push, menyiapkan konfigurasi Reverb, dan membuat kunci VAPID.

```powershell
# Windows (PowerShell), dari folder root proyek
powershell -ExecutionPolicy Bypass -File scripts\setup-backend.ps1
```
```bash
# Linux / macOS / Git Bash
bash scripts/setup-backend.sh
```
Buat database, sesuaikan `DB_USERNAME` / `DB_PASSWORD` di `backend/.env`, lalu:

```sql
CREATE DATABASE kantin_multitenant CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
```bash
cd backend
php artisan migrate --seed   # tabel + akun pengelola + DATA CONTOH (hanya APP_ENV=local)
php artisan test             # harus lulus semua
```

Jalankan **semua proses backend** (API, WebSocket, antrean job Web Push, penjadwal rekonsiliasi pembayaran):
Jalankan **semua proses backend** (API, WebSocket, antrean job Web Push, penjadwal rekonsiliasi pembayaran):

```powershell
cd ..    # kembali ke folder root proyek
powershell -ExecutionPolicy Bypass -File scripts\run-backend.ps1        # hanya komputer ini
powershell -ExecutionPolicy Bypass -File scripts\run-backend.ps1 -Lan   # bisa diakses HP/PC lain di Wi-Fi yang sama
```
```bash
cd .. && bash scripts/run-backend.sh [--lan]
```

### 2. Aplikasi desktop (Windows)

Jalankan **`kantin-multitenant\desktop-tkinter\dist\KantinAdmin\KantinAdmin.exe`** (Python tidak perlu terpasang).
Jika Windows SmartScreen muncul: *More info → Run anyway*. Alamat server bawaan
adalah `http://localhost:8000/api/v1`; bisa diubah lewat halaman login →
*Pengaturan server → Uji & simpan*.

Login: `pengelola` / `kantin123` (lihat bagian *Akun hasil seeder*).

Tanpa `.exe` (Linux/macOS, atau ingin menjalankan dari sumber, butuh Python 3.10+):

```powershell
cd desktop-tkinter
jalankan.bat          # Linux/macOS: bash jalankan.sh
```

### 3. Web pelanggan & layar antrean

Buka terminal baru:

```bash
cd customer-web
copy .env.example .env      # sekali saja (Linux/macOS: cp)
npm install                 # sekali saja
npm run dev                 # http://localhost:5174
```

- Katalog pelanggan: http://localhost:5174
- **Layar antrean publik** (TV/monitor, tekan F11): http://localhost:5174/antrean
- QR meja: http://localhost:5174/meja/{kode} (dicetak dari desktop → *Meja & QR*)

### Menguji dari HP dan PC lain (LAN)

1. Jalankan backend dengan `run-backend.ps1 -Lan`.
2. Di `backend/.env` ganti `REVERB_HOST=localhost` menjadi IP laptop (mis. `192.168.1.10`) dan `KANTIN_CUSTOMER_URL=http://192.168.1.10:5174` (dipakai untuk isi QR meja), lalu restart backend.
3. `customer-web/.env`: `VITE_API_URL=http://192.168.1.10:8000/api/v1`, restart `npm run dev`, buka `http://192.168.1.10:5174` di HP.
4. Desktop di PC lain: `config.ini` → `api_url = http://192.168.1.10:8000/api/v1`.
5. Izinkan port **8000**, **8080** (WebSocket), dan **5174** di Windows Firewall.

> **Web Push butuh HTTPS.** Lewat `http://IP-laptop` tombol notifikasi menampilkan penjelasan dan status tetap diperbarui lewat WebSocket/polling. Untuk menguji push di HP, buka web lewat tunnel HTTPS (mis. `cloudflared tunnel --url http://localhost:5174`) atau pakai server HTTPS (docs/DEPLOYMENT.md). Di iPhone/iPad push hanya tersedia di iOS 16.4+ setelah situs ditambahkan ke Layar Utama.

## Pembayaran QRIS

Mode bawaan adalah **`sandbox` — simulator lokal, bukan pembayaran nyata**. QR-nya tidak bisa dibayar dengan aplikasi apa pun; web pelanggan menampilkan label "SANDBOX LOKAL - bukan pembayaran nyata" dan tombol **Simulasikan pembayaran berhasil (SANDBOX)** (hanya `APP_ENV=local`). Simulasi tetap melewati jalur webhook yang sama: tanda tangan diverifikasi dan notifikasi ganda diabaikan.

### Menghubungkan Midtrans Sandbox

Adapter yang dibangun: **Midtrans Core API** (`payment_type: qris`). Langkah:

1. Daftar akun di dashboard Midtrans, pilih lingkungan **Sandbox**, aktifkan metode pembayaran **QRIS/GoPay**, lalu salin **Server Key** (Settings → Access Keys).
2. Isi kunci dengan salah satu cara:
   - **Per tenant** (dana masuk ke akun merchant masing-masing tenant): desktop → *Tenant* → pilih tenant → **Pembayaran** → penyedia *Midtrans – QRIS*, tempel server key. Kunci disimpan terenkripsi dan tidak pernah ditampilkan lagi.
   - **Satu akun untuk semua tenant**: `backend/.env` → `PAYMENT_PROVIDER=midtrans`, `MIDTRANS_SERVER_KEY=SB-Mid-server-…`, `MIDTRANS_PRODUCTION=false`, lalu restart backend.
3. **Notification URL** (webhook) harus bisa dijangkau Midtrans lewat HTTPS. Saat pengembangan pakai tunnel:
   ```bash
   cloudflared tunnel --url http://localhost:8000     # atau: ngrok http 8000
   ```
   lalu isi `https://<alamat-tunnel>/api/v1/webhooks/payments/midtrans` di dashboard Midtrans (Settings → Payment → Notification URL).
   Tanpa webhook pun pesanan tetap terkonfirmasi lewat tombol **"Saya sudah bayar — cek status"** dan rekonsiliasi otomatis tiap menit (keduanya bertanya langsung ke API Midtrans).
4. Bayar QR sandbox memakai **QRIS Simulator** Midtrans (lihat halaman *Testing Payment on Sandbox* di docs.midtrans.com): tempel URL gambar QR — tautannya muncul di bawah QR pada halaman pembayaran saat memakai Midtrans sandbox.

Aturan yang dijaga backend: status lunas **tidak pernah** diambil dari redirect/klien; hanya dari webhook bertanda tangan sah (SHA-512 Midtrans) dengan nominal yang cocok, atau dari cek status ke API penyedia. Sebelum membuat QR baru, QR lama dicek dan dibatalkan di penyedia agar pelanggan tidak membayar dua kali; uang yang masuk untuk pesanan yang sudah ditutup ditandai **perlu pengembalian dana** di desktop → *Pembayaran*. Split settlement **tidak** diasumsikan tersedia.

## Laporan

Desktop → **Laporan** (pengelola: semua tenant; staf: tenant sendiri). Pilih rentang (tombol cepat *Hari ini, Kemarin, 7 hari, Bulan ini, Bulan lalu*, maks. 92 hari) → kartu ringkasan, grafik pesanan per jam (jam tersibuk disorot), tabel per tenant dan per hari. **Ekspor CSV…** menghasilkan file yang langsung rapi di Excel berbahasa Indonesia. Arsip harian tersimpan otomatis setiap 00.15 (`php artisan kantin:rekap-harian`).

## Ke produksi

Ikuti [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): server Linux dengan satu domain HTTPS (web pelanggan, API, dan WebSocket), Supervisor untuk Reverb & antrean, cron untuk penjadwal dan cadangan database, lalu `php artisan kantin:cek-kesiapan` dan daftar periksa go-live. Alternatif tanpa domain (komputer Windows di jaringan kantin) juga dijelaskan beserta batasannya.

## Akun hasil seeder (APP_ENV=local)

Kata sandi semua akun = nilai `SEED_DEFAULT_PASSWORD` di `.env`, atau **`kantin123`** bila dikosongkan.

| Username | Peran | Tenant |
|---|---|---|
| `pengelola` | Pengelola kantin | semua |
| `staf.t01` … `staf.t08` | Staf tenant | T01 … T08 |

Tenant, menu, harga, dan 12 meja hasil seeder adalah **DATA CONTOH**. Ganti dengan data asli sebelum uji lapangan. Di luar `APP_ENV=local`, seeder hanya membuat akun pengelola dan wajib `SEED_DEFAULT_PASSWORD` diisi.

## Pengujian otomatis

| Bagian | Perintah | Isi |
|---|---|---|
| Backend | `cd backend && php artisan test` | 114 metode tes (+ data provider): **laporan & ekspor**, perintah server, autentikasi, isolasi tenant, katalog, status beban, CRUD, checkout, alur pesanan, **pembayaran** (QR, reuse, kedaluwarsa, webhook sah/palsu/ganda, nominal salah, bayar terlambat, batal, cek status, QR lama dicek & dibatalkan sebelum QR baru), **adapter Midtrans** (Http::fake, tanpa request sungguhan), **meja & layar antrean**, **WebSocket & Web Push** (event, otorisasi kanal, langganan, job) |
| Desktop | `cd desktop-tkinter && pip install -r requirements-dev.txt && python -m pytest` | klien API terhadap server HTTP lokal, klien WebSocket (protokol Pusher), logika antrean/laporan, QR, token, konfigurasi, dan **uji asap seluruh UI** dengan tkinter tiruan |
| Uji beban | `k6 run -e BASE_URL=… loadtest/jam-puncak.k6.js` | 100 pengguna bersamaan + 3× target pesanan jam puncak, ke server staging |

Rencana uji penerimaan (UAT) per peran: [docs/PENGUJIAN.md](docs/PENGUJIAN.md).

### Uji manual alur lengkap (Tahap 3)

1. **Desktop** → login `pengelola` → *Meja & QR* → **Cetak semua QR** (lembar A4 berisi QR katalog + QR tiap meja).
2. **HP** → pindai QR meja (atau buka `/meja/{kode}`) → muncul "Anda duduk di Meja M07".
3. Pilih *Ayam Geprek Mantap* → tambah menu → keranjang → *Makan di tempat* (tertulis "Meja M07 (dari QR) ditautkan otomatis") → **Pesan**.
4. Halaman pembayaran menampilkan QR, nominal, dan hitung mundur 15 menit. Mode sandbox: tekan **Simulasikan pembayaran berhasil (SANDBOX)**. Midtrans: bayar lewat QRIS Simulator.
5. **Desktop** → login `staf.t04` → *Antrean Pesanan*: pesanan muncul **seketika** di kolom *Baru* beserta notifikasi sistem (pojok layar + bunyi + kedipan taskbar). Header menunjukkan "● Real-time tersambung".
6. Di HP tekan **Aktifkan notifikasi** (butuh HTTPS). Staf tekan **Mulai Masak** → **Siap Diambil**: HP menerima push "Pesanan T04-0xx siap diambil", halaman status berubah seketika, dan nomor tampil di kolom *Siap diambil* pada **layar antrean** (`/antrean`).
7. Staf tekan **Sudah Diambil** → konfirmasi → pesanan selesai dan hilang dari layar antrean.
8. **QR kedaluwarsa**: set `PAYMENT_QRIS_EXPIRY_MINUTES=1`, buat pesanan, tunggu → "QR sudah tidak berlaku" → **Buat QR baru**. Pesanan yang tidak dibayar 30 menit menjadi *Kedaluwarsa*.
9. **Pembayaran** (pengelola): lihat transaksi hari ini, filter status/tenant, **Cek status ke penyedia**, dan baris merah *perlu pengembalian dana*.
10. **Isolasi**: `staf.t02` hanya menerima event dan pesanan T02; WebSocket kanal tenant lain ditolak backend.
11. **Tanpa WebSocket**: hentikan jendela *Kantin WebSocket* → header desktop menjadi "Pembaruan berkala (polling)" dan semua layar tetap diperbarui (desktop 10 dtk, pelanggan 5 dtk, layar antrean 10 dtk). Jalankan lagi → tersambung ulang otomatis.

## Struktur folder

```
kantin-multitenant/
├── backend/          Laravel REST API + Reverb (WebSocket)
├── desktop-tkinter/  Python + Tkinter (admin: pengelola & staf)
├── customer-web/     React (pelanggan, QR meja, layar antrean /antrean)
├── deploy/           Nginx, Supervisor, cron, cadangan DB, deploy.sh
├── loadtest/         Uji beban k6
├── docs/             Panduan pengguna, deployment, pengujian, arsitektur, database, API
├── scripts/          setup-backend.*, run-backend.*
```

## Pemecahan masalah

| Gejala | Penyebab umum |
|---|---|
| `could not find driver` saat migrate | Ekstensi `pdo_mysql` belum aktif di `php.ini` |
| `php artisan test` gagal `could not find driver (sqlite)` | Aktifkan `pdo_sqlite` / `sqlite3` di `php.ini` |
| Web/desktop: "Tidak dapat terhubung ke server" | Backend belum jalan, atau `VITE_API_URL` / `config.ini` salah |
| Desktop: "Pembaruan berkala (polling)" terus | Jendela *Kantin WebSocket* belum jalan, `BROADCAST_CONNECTION` bukan `reverb`, `REVERB_HOST` tidak bisa dijangkau, atau port 8080 diblokir firewall |
| Desktop: `No module named tkinter` | Pasang ulang Python dari python.org dengan opsi *tcl/tk and IDLE* |
| `kantin:vapid` gagal membuat kunci di Windows | OpenSSL PHP tidak menemukan `openssl.cnf`; buat kunci dengan `npx web-push generate-vapid-keys` lalu isi `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY` di `.env` |
| Push tidak sampai | Jendela *Kantin Antrean* (`queue:work`) belum jalan, web dibuka lewat HTTP biasa, atau izin notifikasi ditolak; lihat tabel `notifications` (kolom `error_message`) |
| Midtrans 401 / "server key belum diatur" | Server key salah lingkungan (sandbox vs production) atau belum diisi |
| Webhook Midtrans 403 | Server key di backend berbeda dengan akun pengirim notifikasi |
| Port 5174 sudah dipakai | Tutup proses Vite lain; port dikunci agar URL QR tetap konsisten |
