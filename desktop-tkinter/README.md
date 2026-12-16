# Aplikasi Desktop Admin (Python + Tkinter)

Aplikasi untuk **pengelola kantin** dan **staf tenant**. Memakai backend & database yang
sama dengan web pelanggan (REST API Laravel `/api/v1` + WebSocket Laravel Reverb).

| Peran | Halaman |
|---|---|
| Staf tenant | Dashboard (status beban tenant sendiri), **Antrean Pesanan** (Baru → Dimasak → Siap Diambil → Sudah Diambil), Menu & Ketersediaan, Laporan tenant sendiri |
| Pengelola | Dashboard semua tenant, Menu semua tenant, Tenant (+ pengaturan merchant pembayaran), Akun Staf, Meja & QR, Pembayaran, **Laporan** (per tenant/hari/jam, grafik, ekspor CSV) |

## Untuk komputer tenant/pengelola: pakai installer

Komputer operasional cukup menjalankan **`KantinAdmin-Setup-1.0.0.exe`** (Python tidak perlu dipasang).
Installer menanyakan alamat server, membuat ikon, dan bisa menjalankan aplikasi otomatis saat Windows menyala.
Cara membangun installer: [Membuat installer Windows](#membuat-installer-windows). Bagian di bawah ini untuk
pengembang yang menjalankan dari kode sumber.

## Kebutuhan

- Windows 10/11 dengan **Python 3.10 atau lebih baru** dari <https://www.python.org/downloads/>.
  Saat memasang, centang **"Add python.exe to PATH"** dan biarkan opsi **"tcl/tk and IDLE"** tercentang
  (Tkinter ikut terpasang).
- Backend sudah berjalan (lihat README di folder utama: `scripts\run-backend.ps1`).

## Menjalankan

Cara cepat (Windows): klik dua kali **`jalankan.bat`**. Pertama kali, skrip membuat
virtualenv `.venv`, memasang paket, dan menyalin `config.example.ini` → `config.ini`.

Cara manual:

```powershell
cd desktop-tkinter
py -3 -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
copy config.example.ini config.ini     # lalu sesuaikan api_url bila backend di komputer lain
python -m kantin_desktop
```

Akun demo (dari seeder backend): `pengelola` dan staf `staf.t01` … `staf.t08`; kata sandi = `SEED_DEFAULT_PASSWORD` di `.env` backend, atau `kantin123` bila dikosongkan (hanya lingkungan local).

### Alamat server

Cara termudah: halaman login → **Pengaturan server** → isi alamat → **Uji & simpan** (disimpan di
`%APPDATA%\KantinAdmin\config.ini`). Urutan prioritas: variabel `KANTIN_API_URL` → `%APPDATA%\KantinAdmin\config.ini`
→ `config.ini` di folder kerja / folder program → bawaan `http://localhost:8000/api/v1`.

### Menghubungkan ke backend di komputer lain (LAN)

Ubah `config.ini`:

```ini
[server]
api_url = http://192.168.1.10:8000/api/v1
```

atau set variabel lingkungan `KANTIN_API_URL`. Alamat WebSocket (Reverb) **tidak perlu** diatur di
sini: aplikasi mengambilnya dari `GET /api/v1/public/config` setelah login. Pastikan `REVERB_HOST`
di `.env` backend berisi IP yang bisa dijangkau komputer kasir (jalankan backend dengan
`scripts\run-backend.ps1 -Lan`).

## Real-time & notifikasi

- Setelah login, aplikasi tersambung ke Reverb (protokol Pusher). Staf berlangganan kanal privat
  `private-tenant.{id}` (otorisasi lewat `POST /api/broadcasting/auth` dengan token login), semua
  pengguna berlangganan `tenant-load`.
- Pesanan baru yang sudah dibayar langsung muncul di antrean, disertai **notifikasi sistem**
  (jendela kecil di pojok layar + bunyi + kedipan taskbar) walau aplikasi sedang tidak aktif.
- Pesanan yang melewati **1,5× estimasi** ditandai merah dan memunculkan pengingat sekali.
- Bila WebSocket terputus, status di header berubah menjadi "Pembaruan berkala (polling)" dan
  antrean dimuat ulang tiap 10 detik; koneksi dicoba ulang otomatis (jeda 1 → 30 detik).

## Keamanan

- Token login (Sanctum, berlaku 12 jam) disimpan di **Windows Credential Manager** lewat `keyring`,
  bukan di file teks. Token dihapus saat keluar; bila token kedaluwarsa atau akun dinonaktifkan,
  aplikasi kembali ke halaman login.
- Server key Midtrans hanya bisa **ditulis** dari halaman Tenant → Pembayaran; backend menyimpannya
  terenkripsi dan tidak pernah mengirimkannya kembali.
- Semua pembatasan akses (staf hanya tenant sendiri) ditegakkan di backend; aplikasi hanya
  menyembunyikan menu yang tidak relevan.

## Struktur

```
kantin_desktop/
  __main__.py        titik masuk (python -m kantin_desktop)
  config.py          config.ini / KANTIN_API_URL
  api.py             klien REST (requests), ApiError + pesan validasi per field
  realtime.py        klien WebSocket Reverb/Pusher (thread latar, ping/pong, reconnect)
  token_store.py     penyimpanan token (keyring)
  formatting.py      format Rupiah & waktu
  queue_logic.py     kolom antrean, deteksi pesanan baru/terlambat
  qr.py              gambar QR (qrcode + pypng) & lembar cetak HTML
  report_logic.py    rentang tanggal, label, skala grafik laporan
  ui/
    app.py           jendela utama, sesi, eksekusi latar (thread → antrean → after())
    shell.py         sidebar per peran + header status real-time
    widgets.py       tabel, form dialog, toast, notifikasi sistem
    pages/           dashboard, queue, menus, tenants, users, tables, payments, reports
packaging/           PyInstaller spec, Inno Setup, build-windows.ps1, ikon
tests/               pytest (API ke server HTTP lokal, WebSocket tiruan, logika) +
                     uji asap UI memakai tkinter tiruan yang ketat (tests/fake_tk)
```

Semua request HTTP berjalan di thread latar; hasilnya dikirim ke thread UI lewat antrean yang
dikuras `after(50)`, sehingga jendela tidak membeku saat jaringan lambat.

## Membuat installer Windows

```powershell
# Di Windows, dari folder desktop-tkinter. Butuh Python 3.10+ dan Inno Setup 6.3+ (https://jrsoftware.org/isdl.php)
powershell -ExecutionPolicy Bypass -File packaging\build-windows.ps1
```

1. Membuat virtualenv `.venv-build`, memasang paket + PyInstaller, **menjalankan pengujian** (gagal = berhenti).
2. PyInstaller (`packaging/kantin_admin.spec`) → `dist\KantinAdmin\KantinAdmin.exe` beserta Python, Tkinter, dan ikon.
3. Inno Setup (`packaging/installer.iss`) → `dist\installer\KantinAdmin-Setup-<versi>.exe`. Tanpa Inno Setup,
   folder `dist\KantinAdmin` tetap bisa disalin dan dijalankan langsung.

Versi diambil dari `kantin_desktop/__init__.py`. Log aplikasi terpasang: `%APPDATA%\KantinAdmin\kantin-admin.log`.

## Pengujian

```powershell
pip install -r requirements-dev.txt
python -m pytest
```

`tests/test_ui_smoke.py` menjalankan seluruh alur UI (pengaturan server, login, semua halaman, form, antrean,
event real-time, laporan & ekspor, logout, sesi kedaluwarsa) dengan **tkinter tiruan** sehingga bisa jalan tanpa
layar. Uji ini menangkap opsi widget yang salah dan error callback, tetapi tetap perlu dicoba
langsung di Windows untuk tampilan.
