# Rancangan Database

MySQL 8 (utf8mb4). Pengujian otomatis memakai SQLite in-memory dengan migration yang sama. Seluruh skema dibuat oleh migration di `backend/database/migrations`.

Konvensi:

- Uang disimpan sebagai **bilangan bulat rupiah** (`INT UNSIGNED`), tidak memakai float.
- Timestamp disimpan dalam **UTC** (bawaan Laravel). Zona `Asia/Jakarta` (`KANTIN_TIMEZONE`) dipakai untuk tanggal nomor pesanan harian dan laporan per jam.
- **Soft delete** dipakai untuk data master (`users`, `tenants`, `menus`, `tables`) agar transaksi lama tetap bisa dirujuk. Data transaksi (`orders`, `payments`) tidak dihapus; siklusnya dicatat lewat status.
- Kolom enum memakai nilai persis dari proposal.

## ERD

```mermaid
erDiagram
    tenants ||--o{ users : "staf bekerja di"
    tenants ||--o{ menus : memiliki
    tenants ||--o{ orders : menerima
    tenants ||--o{ payments : "menerima dana"
    tenants ||--o{ operational_reports : direkap
    tables  |o--o{ orders : "ditautkan ke"
    orders  ||--|{ order_items : "terdiri atas"
    menus   ||--o{ order_items : "dirujuk oleh"
    orders  ||--o{ payments : "dibayar lewat"
    payments ||--o{ payment_webhook_events : "dikonfirmasi oleh"
    orders  ||--o{ notifications : memicu
    users   ||--o{ activity_logs : melakukan
    users   ||--o{ personal_access_tokens : memiliki

    tenants {
        bigint id PK
        varchar code UK
        varchar name
        varchar slug UK
        bool is_active
        smallint busy_threshold
        smallint full_threshold
        smallint default_estimate_minutes
        varchar payment_provider
        varchar payment_merchant_id
        text payment_credentials "terenkripsi"
    }
    users {
        bigint id PK
        bigint tenant_id FK "null untuk PENGELOLA"
        varchar username UK
        varchar password "bcrypt"
        enum role "PENGELOLA, STAF_TENANT"
        bool is_active
    }
    menus {
        bigint id PK
        bigint tenant_id FK
        varchar name
        int price "rupiah"
        bool is_available
    }
    tables {
        bigint id PK
        varchar number UK
        varchar qr_token UK
        bool is_active
    }
    orders {
        bigint id PK
        bigint tenant_id FK
        bigint table_id FK "nullable"
        date order_date
        int daily_sequence
        varchar order_number
        uuid public_token UK
        varchar customer_session_id
        varchar idempotency_key UK
        enum type
        enum status
        int total_amount
        smallint estimated_minutes
        timestamp paid_at
        timestamp ready_at
    }
    order_items {
        bigint id PK
        bigint order_id FK
        bigint menu_id FK
        varchar menu_name "snapshot"
        int unit_price "snapshot"
        smallint quantity
        varchar note
        int subtotal
    }
    payments {
        bigint id PK
        bigint order_id FK
        bigint tenant_id FK
        varchar provider
        varchar merchant_reference UK
        varchar provider_reference
        int amount
        enum status
        timestamp expires_at
    }
    payment_webhook_events {
        bigint id PK
        varchar provider
        varchar event_key
        bigint payment_id FK
        bool signature_valid
        json payload
    }
    notifications {
        bigint id PK
        bigint order_id FK
        enum type
        enum channel
        enum status
    }
    push_subscriptions {
        bigint id PK
        varchar customer_session_id
        char endpoint_hash UK
    }
    operational_reports {
        bigint id PK
        bigint tenant_id FK
        date report_date
        int total_orders
        int median_processing_seconds
        tinyint busiest_hour
    }
    activity_logs {
        bigint id PK
        bigint user_id FK
        varchar action
        json properties
    }
```

## Kamus data

### `tenants`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `code` | varchar(10), unik | Kode singkat, juga prefiks nomor pesanan (mis. `T03-017`) |
| `name`, `slug` | varchar | `slug` unik, dipakai di URL web pelanggan |
| `is_active` | bool | Menonaktifkan tenant tanpa menghapus |
| `busy_threshold` | smallint, bawaan 5 | Pesanan aktif minimal untuk **RAMAI** |
| `full_threshold` | smallint, bawaan 10 | Pesanan aktif minimal untuk **PENUH** |
| `default_estimate_minutes` | smallint, bawaan 10 | Estimasi bila belum ada riwayat |
| `payment_provider`, `payment_merchant_id` | varchar | Penyedia QRIS tenant (`sandbox`, `midtrans`, atau `null` = bawaan server) dan ID merchant (catatan) |
| `payment_credentials` | text | Kunci API penyedia (mis. `{"server_key": …}` Midtrans), cast `encrypted:array` dengan `APP_KEY`; hanya-tulis lewat API, tidak pernah dikirim ke klien. **Jangan ganti `APP_KEY`** setelah kunci tersimpan, atau kunci harus diisi ulang |

### `users`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `tenant_id` | FK → tenants, nullable | Wajib untuk `STAF_TENANT`, kosong untuk `PENGELOLA` |
| `username` | varchar(50), unik | Disimpan huruf kecil; login tidak peka huruf besar |
| `password` | varchar | Hash bcrypt |
| `role` | enum | `PENGELOLA`, `STAF_TENANT` |
| `is_active` | bool | Akun nonaktif langsung ditolak walau tokennya masih berlaku |
| `last_login_at` | timestamp | |

### `menus`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `tenant_id` | FK → tenants | |
| `price` | int unsigned | Rupiah |
| `is_available` | bool | Menu habis tetap tampil di katalog dengan label "Habis" |

Indeks: `(tenant_id, is_available)`.

### `tables` (meja)
| Kolom | Tipe | Keterangan |
|---|---|---|
| `number` | varchar(10), unik | Mis. `M01` |
| `qr_token` | varchar(64), unik | String acak yang dicetak di QR meja; nomor meja tidak bisa dipalsukan dengan menebak URL |

### `orders`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `tenant_id` | FK | Satu pesanan hanya dari satu tenant |
| `table_id` | FK, nullable | Terisi setelah pelanggan memindai QR meja |
| `order_date`, `daily_sequence` | date, int | Tanggal operasional (zona `KANTIN_TIMEZONE`) + urutan harian; unik per tenant per hari → nomor pesanan tidak ganda |
| `order_number` | varchar(20) | Tampilan, mis. `T03-017` |
| `public_token` | uuid, unik | Kunci halaman status pesanan pelanggan |
| `customer_session_id` | varchar(64) | ID sesi pelanggan tanpa akun |
| `idempotency_key` | varchar(64), unik | Mencegah checkout ganda |
| `type` | enum | `DINE_IN`, `TAKEAWAY` |
| `status` | enum | `MENUNGGU_BAYAR`, `DIBAYAR`, `DIMASAK`, `SIAP_DIAMBIL`, `SELESAI`, `DIBATALKAN`, `KEDALUWARSA` |
| `total_amount` | int | Dihitung server |
| `estimated_minutes` | smallint | Estimasi saat pesanan dibayar; dasar pengingat 1,5× |
| `paid_at`, `cooking_started_at`, `ready_at`, `completed_at`, `cancelled_at`, `expired_at` | timestamp | Jejak waktu siklus; `ready_at − paid_at` = waktu proses |
| `table_linked_at`, `late_reminded_at` | timestamp | Waktu penautan meja; penanda pengingat terlambat sudah dikirim |

Indeks: unik `(tenant_id, order_date, daily_sequence)`, `(tenant_id, status)` untuk antrean & hitung beban, `(tenant_id, ready_at)` untuk median estimasi, `(status, created_at)` untuk job kedaluwarsa.

### `order_items`
Menyimpan `menu_name` dan `unit_price` sebagai **snapshot** saat pesanan dibuat, sehingga perubahan harga tidak mengubah transaksi lama. `note` = catatan per item dari pelanggan (maks. 255 karakter).

### `payments`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `order_id`, `tenant_id` | FK | `tenant_id` disalin untuk laporan pembayaran per tenant |
| `provider` | varchar | `sandbox` (simulator lokal, bukan uang nyata) atau `midtrans` |
| `merchant_reference` | varchar(64), unik | ID transaksi yang kita kirim ke penyedia (`order_id` Midtrans), format `KNT-{nomor}-{yyyymmdd}-{acak6}` |
| `provider_reference` | varchar(100) | ID transaksi dari penyedia; unik bersama `provider` |
| `amount` | int | Harus sama dengan `orders.total_amount` |
| `status` | enum | `PENDING`, `BERHASIL`, `GAGAL`, `KEDALUWARSA`, `DIBATALKAN` |
| `qr_string`, `qr_image_url`, `expires_at` | | Data QRIS dinamis |
| `provider_payload` | json | Respons penyedia untuk audit (QRIS tidak memuat data kartu/rekening); tanda tangan dibuang sebelum disimpan |
| `paid_at`, `failure_reason` | | Waktu lunas menurut penyedia; alasan gagal |

Satu pesanan boleh punya beberapa percobaan pembayaran (mis. QRIS kedaluwarsa lalu dibuat ulang). Sebelum QR baru dibuat, QR lama dicek ke penyedia dan dibatalkan di sana, sehingga dalam keadaan normal hanya satu yang `BERHASIL`. Bila uang tetap masuk untuk pesanan yang sudah ditutup (`KEDALUWARSA`/`DIBATALKAN`), transaksi itu tampil sebagai **perlu pengembalian dana** di desktop (`needs_refund`, dihitung, tidak disimpan).

### `payment_webhook_events`
Log setiap webhook. Unik `(provider, event_key)` sehingga webhook yang dikirim ulang penyedia tidak memproses pembayaran dua kali (Midtrans: `transaction_id:transaction_status:status_code`). `signature_valid` mencatat hasil verifikasi; notifikasi bertanda tangan salah disimpan dengan kunci acak `invalid:{uuid}` agar tidak bisa "mengklaim" kunci event asli. `processed_at`/`processing_error` mencatat hasil pemrosesan.

### `notifications`
Catatan notifikasi per pesanan: `type` (`PESANAN_BARU`, `STATUS_BERUBAH`, `SIAP_DIAMBIL`, `PENGINGAT_TERLAMBAT`), `channel` (`WEBSOCKET`, `WEB_PUSH`), `status` (`PENDING`, `TERKIRIM`, `GAGAL`), `sent_at`, `error_message`. Model: `OrderNotification` (bukan fitur notifikasi database bawaan Laravel).

### `push_subscriptions`
Langganan Web Push per sesi pelanggan: `endpoint` (text) dengan `endpoint_hash` (SHA-256, unik), kunci `public_key` dan `auth_token`, `content_encoding` (`aes128gcm`/`aesgcm`), `last_used_at`. Langganan yang ditolak layanan push (404/410) dihapus otomatis.

### `operational_reports`
Arsip rekap harian per tenant (diisi `php artisan kantin:rekap-harian`, terjadwal 00.15), unik `(tenant_id, report_date)`. Laporan di desktop dihitung langsung dari `orders` agar median rentang tanggal akurat; arsip ini menjadi catatan permanen per hari: jumlah pesanan per status, `total_revenue`, rata-rata dan median waktu proses (detik), `busiest_hour` (0–23), dan `hourly_orders` (JSON 24 angka). Rekap seluruh kantin = jumlah baris semua tenant.

### `activity_logs`
Log aktivitas: `user_id`, `tenant_id`, `action` (mis. `auth.login`, `auth.login_failed`, `order.status_changed`), `subject_type`/`subject_id`, `properties` (JSON, tanpa password/token), `ip_address`, `user_agent`.

### Tabel bawaan
`personal_access_tokens` (Sanctum), `sessions`, `password_reset_tokens`, `cache`, `jobs`, `failed_jobs`.

> Tahap 3 tidak menambah migration: seluruh tabel pembayaran, webhook, meja, notifikasi, dan langganan push sudah dibuat sejak Tahap 1 dan kini dipakai. Tabel `jobs` (bawaan Laravel) dipakai antrean pengiriman Web Push.
