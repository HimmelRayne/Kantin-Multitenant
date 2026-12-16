# Arsitektur Sistem Informasi Kantin Multi-Tenant

Dokumen ini menjelaskan rancangan teknis untuk proposal *Sistem Informasi Kantin Multi-Tenant – Pemesanan Berbasis QR-Table dan Notifikasi Mandiri (Self-Pickup)*. Rancangan database ada di [DATABASE.md](DATABASE.md), daftar endpoint di [API.md](API.md).

## 1. Gambaran umum

```mermaid
flowchart LR
    subgraph Klien
        D["Aplikasi Desktop Admin<br/>Python + Tkinter<br/>(Windows)"]
        W["Web Pelanggan<br/>React + Vite<br/>(browser HP)"]
        L["Layar Antrean Publik<br/>(halaman web /antrean)"]
    end

    subgraph Server
        API["Laravel REST API<br/>/api/v1"]
        WS["Laravel Reverb<br/>WebSocket"]
        Q["Queue worker + scheduler<br/>(Web Push, rekonsiliasi)"]
        DB[("MySQL")]
    end

    PG["Payment Gateway<br/>QRIS dinamis (Midtrans / sandbox lokal)"]
    PUSH["Layanan Web Push<br/>browser"]

    D -- "HTTPS + Bearer token" --> API
    W -- "HTTPS, tanpa login" --> API
    L -- HTTPS --> API
    D <-. "event pesanan baru" .-> WS
    W <-. "status pesanan" .-> WS
    L <-. "nomor dimasak / siap" .-> WS
    API --> DB
    Q --> DB
    API -- "buat QRIS, cek status" --> PG
    PG -- "webhook bertanda tangan" --> API
    Q -- "VAPID" --> PUSH
```

Prinsip utama:

1. **Backend adalah satu-satunya sumber kebenaran.** Desktop, web pelanggan, dan layar antrean tidak saling berkomunikasi langsung; semuanya lewat REST API dan WebSocket milik backend, dengan satu database MySQL.
2. **Aturan bisnis ditegakkan di backend.** Harga dihitung ulang di server, isolasi tenant diterapkan di query dan policy, status pembayaran hanya berubah lewat webhook terverifikasi. Tampilan klien hanya menyembunyikan menu demi kenyamanan, bukan sebagai pengaman.
3. **Integrasi pihak ketiga lewat adapter.** Payment gateway dan Web Push dibungkus interface (`PaymentGateway`, `PushSender`) sehingga penyedia bisa diganti tanpa mengubah logika pesanan. Mode sandbox diberi label jelas.

## 2. Struktur folder

```
kantin-multitenant/
├── backend/                     Laravel 13 REST API (berisi file proyek; kerangka Laravel diunduh skrip setup)
│   ├── app/
│   │   ├── Enums/               TipePesanan, StatusPesanan, StatusPembayaran, StatusBeban, Peran, enum notifikasi
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/{Public,Admin}/
│   │   │   ├── Middleware/      role:…, active
│   │   │   ├── Requests/        validasi input (FormRequest)
│   │   │   └── Resources/       bentuk JSON respons
│   │   ├── Models/              Eloquent + Concerns/BelongsToTenant (isolasi tenant)
│   │   ├── Broadcasting/        TenantChannel (otorisasi kanal privat)
│   │   ├── Console/Commands/    kantin:simulasi-bayar (SIMULASI), sinkron-pembayaran, vapid, rekap-harian, cek-kesiapan, ganti-sandi
│   │   ├── Contracts/           PaymentGateway, PushSender (adapter pihak ketiga)
│   │   ├── Events/              OrderStatusChanged, TenantLoadChanged (WebSocket)
│   │   ├── Jobs/                SendOrderReadyPush
│   │   ├── Payments/            SandboxGateway, MidtransGateway, PaymentGatewayManager, StatusMapper
│   │   ├── Push/                WebPushSender (VAPID)
│   │   ├── Reports/             ReportAccumulator (metrik laporan)
│   │   ├── Exceptions/          InvalidOrderTransition (HTTP 409)
│   │   ├── Policies/            TenantPolicy, MenuPolicy, OrderPolicy (404 untuk tenant lain)
│   │   ├── Services/            OrderService, PaymentService, ReportService, TenantLoadService, Realtime, ActivityLogger
│   │   └── Support/             Median
│   ├── config/{kantin,payment,broadcasting}.php
│   ├── database/{migrations,factories,seeders}
│   ├── routes/{api,channels}.php
│   └── tests/{Feature,Unit}
├── desktop-tkinter/             Python 3.10+ + Tkinter (aplikasi admin Windows)
│   ├── kantin_desktop/          api, realtime (klien Reverb), token_store (keyring), qr, report_logic, ui/pages
│   ├── packaging/               PyInstaller spec, skrip Inno Setup, build-windows.ps1 (installer)
│   └── tests/                   pytest + uji asap UI dengan tkinter tiruan
├── customer-web/                React + Vite + Tailwind, mobile-first (+ layar antrean /antrean)
│   ├── public/sw.js             service worker Web Push
│   └── src/{components,lib,pages}
├── deploy/                      Nginx, Supervisor, cron, cadangan DB, deploy.sh (server Linux)
├── loadtest/                    uji beban k6 jam puncak
├── docs/                        ARSITEKTUR, DATABASE, API, DEPLOYMENT, PENGUJIAN, PANDUAN-PENGGUNA
└── scripts/                     setup-backend.*, run-backend.* (API + Reverb + queue + scheduler)
```

Layar antrean publik adalah rute `/antrean` di aplikasi `customer-web`, karena sama-sama halaman web publik tanpa login.

> Folder `desktop/` (Electron, Tahap 1–2) **tidak dipakai lagi** sejak aplikasi desktop ditulis ulang dengan Python + Tkinter (keputusan pemilik proyek, 7 Desember 2026). Fitur dan alurnya sama; lihat `desktop-tkinter/README.md`.

## 3. Lapisan backend

| Lapisan | Tanggung jawab | Contoh |
|---|---|---|
| Route + middleware | URL, autentikasi, peran, rate limit | `auth:sanctum`, `active`, `role:PENGELOLA`, `throttle:public` |
| FormRequest | Validasi seluruh input | `LoginRequest` |
| Controller | Tipis: panggil policy/service, kembalikan Resource | `TenantController` |
| Policy + scope | Isolasi tenant | `TenantPolicy::view`, `Tenant::visibleTo($user)` |
| Service | Logika bisnis dan transaksi DB | `TenantLoadService`, `OrderService`, `PaymentService`, `ReportService` |
| Adapter | Integrasi pihak ketiga | `PaymentGateway` (`SandboxGateway`, `MidtransGateway`), `PushSender` (`WebPushSender`) |
| Resource | Bentuk JSON, menyaring data sensitif | `PublicTenantResource` tidak memuat ambang/merchant |

## 4. Autentikasi dan otorisasi

- **Staf dan pengelola** login dari aplikasi desktop dengan username + kata sandi. Backend mengembalikan **Sanctum personal access token** (Bearer) yang berlaku 12 jam (`KANTIN_TOKEN_TTL_HOURS`).
- Aplikasi desktop (Python) menyimpan token di **Windows Credential Manager** lewat `keyring`, bukan di file teks. Token dihapus saat keluar.
- Kanal WebSocket privat `private-tenant.{id}` diotorisasi lewat `POST /api/broadcasting/auth` dengan token yang sama (`auth:sanctum` + `active`); staf hanya bisa berlangganan kanal tenantnya.
- Karena token dikirim lewat header (bukan cookie), endpoint tidak rentan CSRF. Jika kelak ada panel admin berbasis browser dengan cookie, aktifkan mode SPA Sanctum + CSRF.
- **Pelanggan tidak login.** Web pelanggan membuat ID sesi acak di `localStorage` dan mengirimnya di header `X-Customer-Session`. ID ini dipakai untuk rate limit dan (Tahap 2–3) untuk mengaitkan pesanan dan langganan Web Push. Halaman status pesanan memakai `public_token` (UUID acak) agar pesanan orang lain tidak bisa ditebak.
- **Peran:** `PENGELOLA` dan `STAF_TENANT`. Middleware `role:` membatasi endpoint khusus pengelola. Middleware `active` menolak token milik akun yang dinonaktifkan atau staf yang tenantnya dinonaktifkan, dan langsung mencabut tokennya.
- **Isolasi tenant** diterapkan dua lapis: query daftar memakai scope `visibleTo($user)`, dan akses satu data memakai policy yang mengembalikan **404** (bukan 403) agar keberadaan data tenant lain tidak bocor. Diuji di `tests/Feature/TenantIsolationTest.php`.

## 5. Status beban dan estimasi

- **Pesanan aktif** = pesanan berstatus `DIBAYAR` atau `DIMASAK` (pekerjaan dapur yang belum selesai). `MENUNGGU_BAYAR` belum dihitung karena belum tentu dibayar; `SIAP_DIAMBIL` sudah tidak membebani dapur.
- **Status beban**: `LANCAR` bila aktif < ambang Ramai, `RAMAI` bila ≥ ambang Ramai, `PENUH` bila ≥ ambang Penuh. Bawaan 5 dan 10 (sesuai proposal: 0–4, 5–9, ≥10), dapat diubah pengelola per tenant.
- **Estimasi menit** = median durasi `paid_at → ready_at` dari 10 pesanan terakhir yang sudah siap, dibulatkan ke atas. Bila belum ada riwayat, memakai `default_estimate_minutes` tenant (bawaan 10).
- Status beban **hanya informasi dan peringatan**; tidak pernah menolak pesanan.
- **Pengingat ke staf** muncul bila pesanan `DIBAYAR`/`DIMASAK` melewati `paid_at + 1,5 × estimated_minutes`. Estimasi dicatat saat pesanan dibayar. API mengirim `is_late` dan `late_at`; aplikasi desktop memberi bingkai merah dan notifikasi sistem (jendela kecil di pojok layar, bunyi, kedipan taskbar) sekali per pesanan.
- Perubahan status beban disiarkan lewat kanal publik `tenant-load` sehingga katalog pelanggan dan dashboard desktop berubah seketika.

## 6. Alur pesanan dan pembayaran

```mermaid
stateDiagram-v2
    [*] --> MENUNGGU_BAYAR: checkout (harga dihitung server)
    MENUNGGU_BAYAR --> DIBAYAR: webhook BERHASIL (signature valid) / cek status ke penyedia
    MENUNGGU_BAYAR --> KEDALUWARSA: batas waktu bayar (30 menit) habis
    MENUNGGU_BAYAR --> DIBATALKAN: pelanggan membatalkan
    DIBAYAR --> DIMASAK: staf tekan "Mulai Masak"
    DIMASAK --> SIAP_DIAMBIL: staf tekan "Siap Diambil" (1 ketukan)
    SIAP_DIAMBIL --> SELESAI: staf tekan "Sudah Diambil" (+ konfirmasi nomor)
    SELESAI --> [*]
```

Semua perubahan status lewat `App\Services\OrderService`:

| Metode | Dipanggil oleh | Catatan |
|---|---|---|
| `create()` | `POST /public/orders` | harga dari DB, satu tenant, nomor urut harian, idempotensi |
| `markPaid()` | `PaymentService` setelah webhook bertanda tangan sah atau cek status ke penyedia | aman dipanggil berulang |
| `linkTable()` | `POST /public/orders/{token}/table` (QR meja) | hanya sesi pemilik pesanan |
| `markExpired()`, `markCancelled()` | rekonsiliasi terjadwal, tombol batal pelanggan | |
| `changeStatus()` | tombol staf di desktop | hanya `DIMASAK`, `SIAP_DIAMBIL`, `SELESAI`; transisi tidak sah → HTTP 409; ketukan ganda ke status yang sama tidak dianggap error; baris pesanan dikunci (`lockForUpdate`) |

Pengelola hanya memantau pesanan; perubahan status dilakukan staf tenant pemilik pesanan.

Pencegahan duplikasi dan manipulasi:

- **Harga**: klien hanya mengirim `menu_id`, jumlah, dan catatan. Server mengambil harga dari tabel `menus`, menyalin nama dan harga ke `order_items` (snapshot), lalu menghitung total.
- **Satu pesanan = satu tenant**: semua `menu_id` harus milik tenant yang sama; ditolak bila tidak.
- **Checkout ganda**: klien mengirim `idempotency_key` (UUID per checkout); kolom unik di `orders` membuat request ulang mengembalikan pesanan yang sama, bukan pesanan baru.
- **Nomor pesanan**: urutan harian per tenant dibuat di dalam transaksi dengan kunci baris, dan dijaga indeks unik `(tenant_id, order_date, daily_sequence)`.
- **Webhook ganda**: setiap webhook dicatat di `payment_webhook_events` dengan kunci unik `(provider, event_key)`; webhook yang dikirim ulang tidak diproses dua kali.
- **Redirect pembayaran tidak dipercaya**: status `DIBAYAR` hanya diset dari webhook yang tanda tangannya valid, atau dari pengecekan status langsung ke API penyedia.

## 7. Integrasi pihak ketiga

**Payment gateway.** Interface `App\Contracts\PaymentGateway`: `createQris()`, `fetchStatus()`, `cancel()`, `verifyNotification()`, `statusFromNotification()`, `eventKey()`, `amountFromNotification()`. `PaymentGatewayManager` memilih adapter per tenant (`tenants.payment_provider`, atau `PAYMENT_PROVIDER`).

- `SandboxGateway` — **simulator lokal, bukan pembayaran nyata.** Dipakai bila belum ada kredensial. QR berisi teks `SANDBOX-KANTIN|…`; web pelanggan menampilkan label "SANDBOX LOKAL - bukan pembayaran nyata" dan tombol simulasi (hanya `APP_ENV=local`). Notifikasinya tetap ditandatangani HMAC dan diproses lewat jalur webhook yang sama.
- `MidtransGateway` — Midtrans Core API (`POST /v2/charge` dengan `payment_type: qris`, `GET /v2/{order_id}/status`, `POST /v2/{order_id}/cancel`), verifikasi `signature_key` SHA-512. Server key bisa per tenant (kolom `payment_credentials`, dienkripsi cast `encrypted:array`) sehingga dana masuk ke akun merchant masing-masing tenant; bila kosong memakai `MIDTRANS_SERVER_KEY`. **Split settlement tidak diasumsikan tersedia**: satu tenant = satu akun merchant, atau satu akun kantin bersama (pembagian ke tenant di luar sistem).
- Pemanggilan API penyedia dilakukan **di luar transaksi database**; status hanya berubah lewat webhook terverifikasi, cek status ke penyedia, atau rekonsiliasi terjadwal (`kantin:sinkron-pembayaran`).

**WebSocket (Laravel Reverb).** Event `OrderStatusChanged` dan `TenantLoadChanged` (`ShouldBroadcastNow`) dikirim oleh service `Realtime` **setelah** transaksi selesai; kegagalan siaran hanya dicatat di log sehingga pesanan tidak pernah gagal karena WebSocket.

| Kanal | Jenis | Pendengar | Event |
|---|---|---|---|
| `private-tenant.{id}` | privat (token Sanctum) | desktop staf | `order.changed` |
| `order.{public_token}` | publik, token tak tertebak | web pelanggan | `order.changed` |
| `queue-board` | publik | layar antrean | `order.changed` |
| `tenant-load` | publik | katalog pelanggan, dashboard desktop | `tenant.load` |

Semua klien tetap melakukan polling cadangan (lebih jarang bila WebSocket tersambung) dan menyambung ulang otomatis dengan jeda bertahap.

**Web Push.** Setelah membayar, pelanggan dapat menekan "Aktifkan notifikasi". Browser mendaftarkan service worker `/sw.js`, berlangganan dengan kunci VAPID publik, lalu mengirim langganan ke backend (`push_subscriptions`, per sesi pelanggan; host endpoint dibatasi ke layanan push browser). Saat staf menekan "Siap Diambil", job `SendOrderReadyPush` mengirim notifikasi lewat `minishlink/web-push` dan mencatat hasilnya di `notifications`. Keterbatasan yang ditampilkan ke pelanggan: Web Push hanya di HTTPS (atau `localhost`); di iPhone/iPad hanya iOS 16.4+ setelah situs ditambahkan ke Layar Utama. Halaman status (WebSocket + polling) dan layar antrean publik tetap menjadi cadangan.

**QR meja.** Setiap meja punya `qr_token` acak; QR berisi `KANTIN_CUSTOMER_URL/meja/{qr_token}`. Halaman itu menyimpan meja di HP selama 3 jam, menautkan otomatis pesanan makan di tempat milik sesi tersebut yang belum punya meja, dan pesanan makan di tempat berikutnya langsung membawa `table_token`. Pengelola mencetak QR katalog + QR semua meja dari aplikasi desktop (lembar A4 HTML) dan bisa membuat ulang QR yang bocor.

## 8. Keamanan (ringkasan per tahap)

| Kebutuhan | Penerapan | Tahap |
|---|---|---|
| RBAC | middleware `role:`, policy, scope `visibleTo` | 1 |
| Validasi request | FormRequest di setiap endpoint tulis | 1+ |
| Password hashing | bcrypt (cast `hashed`) | 1 |
| Rate limiting | login 5/menit per username+IP; publik 60/menit per sesi + 1200/menit per IP; checkout 10/menit per sesi; admin 240/menit per user | 1–2 |
| CSRF | tidak relevan untuk Bearer token; dicatat bila ada mode cookie | 1 |
| Logging | `activity_logs` (login, logout, perubahan data) + log harian Laravel | 1+ |
| Isolasi tenant | query + policy, diuji otomatis | 1 |
| Pencegahan pesanan ganda | `idempotency_key` unik, transaksi + kunci baris | 2 |
| Manipulasi harga | harga dari server, snapshot di `order_items` | 2 |
| Validasi webhook | signature penyedia (SHA-512 Midtrans / HMAC sandbox), cek nominal, log idempoten `(provider, event_key)` | 3 |
| Pembayaran ganda | QR lama dicek & dibatalkan di penyedia sebelum QR baru; pembayaran terlambat ditandai `needs_refund` | 3 |
| Kredensial penyedia | server key terenkripsi di DB, hanya-tulis lewat API, tidak pernah dikirim ke klien | 3 |
| SSRF Web Push | host endpoint langganan dibatasi ke layanan push browser | 3 |
| Kanal WebSocket privat | otorisasi Sanctum + `TenantChannel` (staf hanya tenantnya) | 3 |
| HTTPS | Nginx + Let's Encrypt (TLS 1.2+), HSTS, header keamanan (`deploy/nginx/kantin.conf`); Reverb lewat `wss://` | 4 |
| Konfigurasi produksi | `kantin:cek-kesiapan` menolak `APP_DEBUG=true` dan simulator sandbox di produksi | 4 |
| Pemulihan | cadangan database harian 30 hari (`deploy/backup-db.sh`), `kantin:ganti-sandi` untuk akun terkunci | 4 |

## 9. Keputusan desain

Dikonfirmasi pemilik proyek (6 Desember 2026):

1. **Perangkat staf tenant: hanya aplikasi desktop** (Windows). Sejak 7 Desember 2026 aplikasi desktop memakai **Python + Tkinter** (sebelumnya Electron). Tombol aksi antrean tetap berukuran ≥ 60 px sesuai proposal.
2. **`SELESAI` ditandai staf** dengan tombol "Sudah Diambil", disertai konfirmasi nomor pesanan agar tidak salah tutup.
3. **Pembayaran memakai QRIS dinamis** (QR baru per transaksi, nominal terkunci). Adapter yang dibangun: **Midtrans** (Core API QRIS, sandbox tersedia, webhook bertanda tangan, server key per tenant) dan **simulator sandbox lokal**. Penyedia lain dapat ditambah sebagai adapter baru tanpa mengubah alur pesanan.

Keputusan teknis lain:

4. **Pesanan `DINE_IN` yang tidak ditautkan ke meja** diperlakukan sebagai `TAKEAWAY` untuk pemanggilan (`Order::effectiveType()`); tipe aslinya tetap tersimpan untuk laporan.
5. **Nomor pesanan dibuat saat checkout** (bukan saat dibayar) agar pelanggan langsung melihat nomornya. Pesanan yang tidak dibayar membuat nomor urut berlubang; ini wajar.
6. **Pembaruan otomatis memakai WebSocket** (Tahap 3) dengan polling sebagai cadangan: desktop 30 detik bila tersambung / 10 detik bila tidak, pelanggan 30 / 5 detik, layar antrean 30 / 10 detik.
7. **Batas waktu**: QR berlaku 15 menit (`PAYMENT_QRIS_EXPIRY_MINUTES`); pesanan yang belum dibayar 30 menit setelah dibuat menjadi `KEDALUWARSA` (`PAYMENT_ORDER_WINDOW_MINUTES`).
8. **Laporan dihitung langsung dari `orders`** untuk rentang tanggal apa pun (maks. 92 hari) agar rata-rata dan median gabungan akurat; `operational_reports` menjadi arsip harian yang diisi tiap malam. Staf melihat laporan tenantnya sendiri.
9. **Satu domain untuk semua** di produksi: web pelanggan di `/`, API di `/api`, WebSocket di `/app` — tidak perlu CORS dan cukup satu sertifikat.
10. **Aplikasi desktop didistribusikan sebagai installer Windows** (PyInstaller + Inno Setup) sehingga komputer tenant tidak perlu memasang Python; alamat server ditanyakan saat instalasi dan dapat diubah dari halaman login.

## 10. Pemetaan class diagram ke implementasi

| Kelas (proposal) | Tabel | Model | Catatan |
|---|---|---|---|
| Pengguna, StafTenant, Pengelola | `users` | `User` | satu tabel, dibedakan kolom `role` |
| Tenant | `tenants` | `Tenant` | `statusBeban` dihitung, tidak disimpan |
| Menu | `menus` | `Menu` | |
| Pesanan | `orders` | `Order` | |
| ItemPesanan | `order_items` | `OrderItem` | snapshot nama & harga |
| Pembayaran | `payments` | `Payment` | 1 pesanan bisa punya beberapa percobaan |
| Meja | `tables` | `DiningTable` | `qr_token` acak |
| Pelanggan (sesi) | – | – | `customer_session_id` di `orders` & `push_subscriptions` |
| Notifikasi | `notifications` | `OrderNotification` | |
| LayarPublik | – | – | halaman `/antrean`; data dari `GET /public/queue-board` + kanal `queue-board` |
| LaporanOperasional | `operational_reports` | `OperationalReport` | arsip harian; laporan rentang dari `ReportService` |
| (pendukung) | `payment_webhook_events`, `activity_logs`, `personal_access_tokens` | | idempotensi webhook, log aktivitas, token Sanctum |
