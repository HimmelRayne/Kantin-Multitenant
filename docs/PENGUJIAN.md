# Pengujian

Pengujian berlapis: **otomatis** (dijalankan tiap perubahan), **uji beban** (sebelum go-live), dan **uji penerimaan pengguna / UAT** (bersama pengelola dan staf tenant). Kode kebutuhan mengacu ke tabel spesifikasi di proposal (bagian 3.3–3.4).

## 1. Pengujian otomatis

| Bagian | Perintah | Cakupan |
|---|---|---|
| Backend (PHPUnit, SQLite in-memory) | `cd backend && php artisan test` | 114 metode tes, ±30 detik |
| Desktop (pytest) | `cd desktop-tkinter && python -m pytest` | 35 tes (1 dilewati bila paket `qrcode` tidak terpasang) |
| Web pelanggan | `cd customer-web && npm run build` | kompilasi; alur diuji manual (bagian 3) |

### Backend — daftar berkas tes

| Berkas | Yang diuji |
|---|---|
| `AuthTest` | login/logout, akun & tenant nonaktif, token akun yang dinonaktifkan langsung ditolak, rate limit login |
| `TenantIsolationTest` | staf tidak bisa membaca/mengubah data tenant lain (404), pengelola bisa semua |
| `PublicCatalogTest` | katalog 8 tenant tanpa login, menu habis, tenant nonaktif tersembunyi |
| `TenantLoadServiceTest`, `Unit/LoadStatusTest`, `Unit/MedianTest` | estimasi median 10 pesanan terakhir, ambang Lancar/Ramai/Penuh |
| `TenantManagementTest`, `UserManagementTest`, `MenuManagementTest` | CRUD pengelola, validasi, ambang beban, hak akses |
| `CheckoutTest` | harga dari server (anti manipulasi), nomor urut per tenant, idempotency key (anti pesanan ganda), menu tenant lain/habis ditolak, rate limit checkout |
| `OrderFlowTest` | DIBAYAR → DIMASAK → SIAP_DIAMBIL → SELESAI, transisi melompat ditolak (409), ketukan ganda aman, pengingat 1,5× estimasi, simulasi bayar ditolak di produksi |
| `PaymentFlowTest` | QR sandbox, pakai ulang QR, kedaluwarsa, webhook sah/palsu/ganda, nominal salah, bayar terlambat (perlu refund), pembatalan hanya oleh sesi pemilik, cek status |
| `MidtransGatewayTest` | permintaan charge/status/cancel ke Midtrans (Http::fake, tanpa request sungguhan), tanda tangan SHA-512, QR lama dicek & dibatalkan sebelum QR baru |
| `TableAndQueueBoardTest` | QR meja, penautan meja hanya oleh sesi pemilik, `table_token` saat checkout, layar antrean |
| `RealtimeAndPushTest` | event WebSocket, otorisasi kanal privat per tenant, langganan Web Push (allowlist host), job notifikasi siap diambil |
| `ReportTest` | laporan per tenant/hari/jam, rata-rata & median proses, jam tersibuk, pendapatan tanpa pembayaran terlambat, isolasi staf, ekspor CSV, arsip harian idempoten |
| `ConsoleCommandTest` | `kantin:ganti-sandi` (mencabut semua sesi), `kantin:cek-kesiapan` (gagal bila debug/simulator di produksi) |

### Desktop — daftar berkas tes

| Berkas | Yang diuji |
|---|---|
| `test_api.py` | klien REST terhadap server HTTP lokal sungguhan: token Bearer, galat validasi per field, 401 → keluar sesi, 429, koneksi putus |
| `test_realtime.py` | klien WebSocket protokol Pusher: langganan kanal publik/privat, ping/pong, sambung ulang otomatis |
| `test_queue_logic.py`, `test_formatting.py`, `test_report_logic.py`, `test_config.py`, `test_qr_and_tokens.py` | logika tanpa tampilan |
| `test_ui_smoke.py` → `ui_harness.py` | **seluruh alur tampilan** dengan tkinter tiruan yang ketat: pengaturan server, login, semua halaman kedua peran, form tambah/ubah + galat 422, antrean & notifikasi, event real-time, laporan & ekspor, logout, sesi kedaluwarsa |

Tkinter tiruan menolak nama opsi widget, warna, huruf, dan opsi tata letak yang salah, sehingga kesalahan yang biasanya baru terlihat saat aplikasi dibuka ikut tertangkap. Tampilan tetap perlu dilihat langsung di Windows (bagian 3).

## 2. Uji beban (NFR kinerja & skalabilitas)

Alat: [k6](https://k6.io). Jalankan **ke server staging** (bukan produksi) dengan `PAYMENT_PROVIDER=sandbox`:

```bash
k6 run -e BASE_URL=https://staging.kantin.kampus.ac.id/api/v1 loadtest/jam-puncak.k6.js
```

| Skenario | Beban |
|---|---|
| Pengunjung | naik ke 100 pengguna bersamaan, 8 menit: buka katalog, menu, layar antrean |
| Pemesan | 10 pesanan/menit (3× target 200 pesanan/jam): pesan, buat QR, pantau status |

Ambang lulus (otomatis dicek k6): katalog & menu p95 < 1,5 dtk; pesan, QR, status, antrean p95 < 1 dtk; galat < 1%.

Target waktu tayang perubahan status (≤ 1 dtk di dashboard, ≤ 2 dtk ke pelanggan, < 1 dtk di layar publik) diukur manual: tekan tombol di desktop sambil merekam layar HP dan monitor antrean, lalu hitung selisih bingkai video.

## 3. Uji penerimaan pengguna (UAT)

Lakukan di lingkungan staging atau di kantin di luar jam operasional, memakai HP pelanggan sungguhan (Android & iPhone), satu komputer per tenant, dan monitor antrean. Tandai ✅/❌ dan catat temuan.

### Pelanggan (web, tanpa akun)

| No | Skenario | Hasil yang diharapkan | Kebutuhan |
|---|---|---|---|
| P1 | Pindai QR katalog dengan kamera HP | Daftar 8 tenant + status beban tampil < 1,5 dtk, tanpa instal aplikasi | Katalog, NFR kinerja |
| P2 | Pesan 2 menu + catatan "tidak pedas", pilih Bawa pulang | Selesai ≤ 5 langkah: katalog → tenant → tambah → keranjang → pesan | Katalog, NFR kemudahan |
| P3 | Coba menambah menu dari tenant kedua | Sistem meminta mengosongkan keranjang (1 pesanan = 1 tenant) | Katalog |
| P4 | Tenant berstatus Penuh | Peringatan muncul sebelum bayar, pesanan tetap bisa dilanjutkan | Estimasi & beban |
| P5 | Bayar QRIS (Midtrans sandbox / nyata nominal kecil) | Status berubah ke "Pembayaran diterima" otomatis tanpa memuat ulang | Pembayaran |
| P6 | Biarkan QR habis waktu | "QR sudah tidak berlaku" → Buat QR baru berhasil; QR lama tidak bisa dibayar | Pembayaran |
| P7 | Batalkan pesanan sebelum bayar | Pesanan Dibatalkan, QR nonaktif | Pembayaran |
| P8 | Makan di tempat → pindai QR meja setelah bayar | "Tertaut ke Meja M07"; nomor meja tampil di desktop staf | Penautan meja |
| P9 | Aktifkan notifikasi lalu kunci HP | Push "Pesanan … siap diambil" muncul saat staf menekan Siap Diambil (Android Chrome; iPhone via Layar Utama iOS 16.4+) | Notifikasi |
| P10 | Halaman status tetap terbuka | Bunyi + getar saat siap diambil, banner hijau | Notifikasi |
| P11 | Matikan data HP 1 menit lalu nyalakan | Status menyusul otomatis | NFR keandalan |
| P12 | Tekan "Pesan" dua kali cepat / jaringan lambat | Hanya satu pesanan terbentuk | NFR tidak ada pesanan ganda |

### Staf tenant (desktop)

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| S1 | Login `staf.t0x` | Hanya menu Dashboard, Antrean, Menu, Laporan; data tenant lain tidak terlihat |
| S2 | Pesanan baru dibayar | Muncul di kolom Baru ≤ 1 dtk + notifikasi pojok layar + bunyi + kedipan taskbar |
| S3 | Mulai Masak → Siap Diambil | Satu klik per langkah, tombol besar (≥ 60 px); layar antrean & HP pelanggan berubah |
| S4 | Sudah Diambil | Muncul konfirmasi; pesanan hilang dari antrean |
| S5 | Pesanan melewati 1,5× estimasi | Kartu berbingkai merah + pengingat sekali |
| S6 | Tandai menu habis | Menu tidak bisa dipesan di katalog seketika |
| S7 | Cabut kabel jaringan 1 menit | Header "Pembaruan berkala (polling)" → kembali "Real-time tersambung" otomatis |

### Pengelola (desktop)

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| A1 | Tambah tenant baru + akun staf + menu | Tampil di katalog tanpa perubahan kode |
| A2 | Ubah ambang Ramai/Penuh | Status beban di katalog mengikuti |
| A3 | Nonaktifkan akun staf | Staf langsung keluar dari aplikasi |
| A4 | Meja & QR → Cetak semua QR | Lembar A4 QR katalog + semua meja aktif |
| A5 | Buat ulang QR meja | QR lama tidak bisa dipakai |
| A6 | Pembayaran: filter hari ini, cek status | Status dari penyedia; baris "perlu pengembalian dana" bila ada |
| A7 | Laporan bulan ini → ekspor CSV ketiga jenis | Angka cocok dengan hitungan manual dari antrean; CSV terbuka rapi di Excel |
| A8 | Pengaturan server di halaman login | Alamat tersimpan, aplikasi terhubung ke server baru |

### Layar antrean publik

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| L1 | Buka `/antrean` di TV (F11) | 8 tenant terbaca dari jarak ±3 m; menyesuaikan resolusi 1366×768 sampai 4K |
| L2 | Staf menekan Siap Diambil | Nomor pindah ke kolom Siap diambil < 1 dtk dan berkedip 15 dtk |
| L3 | Hentikan Reverb | Tampil "Diperbarui berkala", data tetap diperbarui tiap 10 dtk |

### Keamanan (pemeriksaan singkat)

| No | Pemeriksaan | Hasil yang diharapkan |
|---|---|---|
| K1 | Akses `http://<domain>` | Dialihkan ke HTTPS (TLS 1.2+) |
| K2 | Ubah harga di request checkout (DevTools) | Total tetap dihitung server |
| K3 | Kirim webhook palsu (`curl` tanpa tanda tangan sah) | 403, pesanan tidak berubah |
| K4 | Token staf T01 memanggil `/api/v1/admin/tenants/2/menus` | 404 |
| K5 | Database | Tidak ada data kartu/rekening pelanggan; server key Midtrans terenkripsi |
| K6 | `php artisan kantin:cek-kesiapan` di produksi | Tidak ada GAGAL |

## 4. Catatan hasil

Catat setiap temuan dengan format: *No skenario — langkah — hasil sebenarnya — tangkapan layar — tingkat (kritis/sedang/ringan)*. Temuan kritis (pembayaran, pesanan hilang/ganda, kebocoran data antar-tenant) wajib diperbaiki sebelum go-live.
