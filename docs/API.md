# Dokumentasi REST API

Base URL pengembangan: `http://localhost:8000/api/v1`

Semua respons berformat JSON. Kirim header `Accept: application/json` di setiap request.

## Konvensi

**Autentikasi (desktop):** header `Authorization: Bearer <token>` dari endpoint login.

**Sesi pelanggan (web):** header `X-Customer-Session: <id acak>` (dibuat otomatis oleh web pelanggan). Tidak memerlukan login.

**Format error:**

| Status | Arti | Contoh body |
|---|---|---|
| 401 | Belum login / token tidak valid atau kedaluwarsa | `{"message": "Unauthenticated."}` |
| 403 | Peran tidak berhak, atau akun/tenant nonaktif | `{"message": "Anda tidak memiliki akses ke fitur ini."}` |
| 404 | Data tidak ada, **atau milik tenant lain** | `{"message": "..."}` |
| 422 | Validasi gagal | `{"message": "...", "errors": {"username": ["..."]}}` |
| 429 | Terlalu banyak request (rate limit) | `{"message": "Too Many Attempts."}` |
| 5xx | Kesalahan server (detail disembunyikan bila `APP_DEBUG=false`) | |

**Rate limit:**

| Grup | Batas |
|---|---|
| `POST /auth/login` | 5 per menit per kombinasi username + IP |
| `/public/*` | 60 per menit per sesi pelanggan, dan 1200 per menit per IP (banyak pelanggan bisa berbagi IP Wi-Fi kampus) |
| `POST /public/orders` | tambahan 10 checkout per menit per sesi |
| `/admin/*` | 240 per menit per pengguna |
| `POST /webhooks/payments/*` | 300 per menit per IP |

---

## Tahap 1 — fondasi

### `GET /health`
Cek API dan koneksi database. Tanpa login.

```json
{ "status": "ok", "app": "Kantin Multi-Tenant", "database": "ok", "time": "2026-12-04T13:00:00+00:00" }
```
Mengembalikan **503** dengan `"database": "error"` bila database tidak dapat dihubungi.

### `POST /auth/login`
Login pengelola atau staf tenant.

Request:
```json
{ "username": "staf.t01", "password": "kantin123", "device_name": "desktop-admin" }
```

Respons 200:
```json
{
  "token": "3|Qf9…",
  "token_type": "Bearer",
  "expires_at": "2026-12-05T01:00:00+00:00",
  "user": {
    "id": 2,
    "name": "Staf Warung Nasi Bu Sri",
    "username": "staf.t01",
    "email": null,
    "role": "STAF_TENANT",
    "role_label": "Staf Tenant",
    "is_active": true,
    "tenant": { "id": 1, "code": "T01", "name": "Warung Nasi Bu Sri" },
    "last_login_at": "2026-12-04T13:00:00+00:00"
  }
}
```

Respons 422 bila username/kata sandi salah, akun nonaktif, atau tenant staf nonaktif (pesan di `errors.username`).

### `GET /auth/me` 🔒
Data pengguna yang sedang login (bentuk sama dengan `user` di atas, dibungkus `data`).

### `POST /auth/logout` 🔒
Mencabut token yang sedang dipakai. Respons **204** tanpa body.

### `GET /public/tenants`
Katalog tenant aktif untuk web pelanggan, urut berdasarkan kode.

```json
{
  "data": [
    {
      "id": 1,
      "code": "T01",
      "name": "Warung Nasi Bu Sri",
      "slug": "warung-nasi-bu-sri",
      "description": "Nasi rames dan lauk harian (data contoh)",
      "load": { "status": "LANCAR", "active_orders": 2, "estimated_minutes": 8 }
    }
  ]
}
```
Tidak memuat ambang beban maupun data merchant.

### `GET /public/tenants/{slug}`
Detail tenant aktif beserta **semua** menunya (menu tersedia lebih dulu). Tenant nonaktif atau tidak ada → 404.

```json
{
  "data": {
    "id": 4, "code": "T04", "name": "Ayam Geprek Mantap", "slug": "ayam-geprek-mantap",
    "description": "…",
    "load": { "status": "PENUH", "active_orders": 11, "estimated_minutes": 18 },
    "menus": [
      { "id": 13, "tenant_id": 4, "name": "Ayam Geprek Keju", "description": null, "price": 19000, "is_available": true },
      { "id": 15, "tenant_id": 4, "name": "Ayam Geprek Sambal Matah", "description": null, "price": 17000, "is_available": false }
    ]
  }
}
```

### `GET /admin/tenants` 🔒
- **Pengelola:** semua tenant (termasuk nonaktif).
- **Staf:** hanya tenant miliknya (difilter di backend).

```json
{
  "data": [
    {
      "id": 1, "code": "T01", "name": "Warung Nasi Bu Sri", "slug": "warung-nasi-bu-sri",
      "description": "…", "is_active": true,
      "busy_threshold": 5, "full_threshold": 10, "default_estimate_minutes": 10,
      "menus_count": 4,
      "load": { "active_orders": 2, "status": "LANCAR", "estimated_minutes": 8, "estimate_sample_size": 10 },
      "payment": { "provider": null, "merchant_id": null, "has_credentials": false }
    }
  ]
}
```
Objek `payment` hanya muncul untuk pengelola; kredensial tidak pernah dikirim.

### `GET /admin/tenants/{id}` 🔒
Satu tenant. Staf yang membuka tenant lain mendapat **404**.

### `GET /admin/tenants/{id}/menus` 🔒
Semua menu tenant. Staf yang membuka menu tenant lain mendapat **404**.

### `GET /admin/users` 🔒 Pengelola
Daftar semua akun beserta tenantnya. Staf mendapat **403**.

🔒 = wajib `Authorization: Bearer <token>`.

---

## Tahap 2 — operasional

### Tenant (pengelola)

#### `POST /admin/tenants` 🔒 Pengelola
```json
{ "code": "T09", "name": "Warung Baru", "description": "…",
  "busy_threshold": 5, "full_threshold": 10, "default_estimate_minutes": 10 }
```
`code` 2–10 huruf kapital/angka (huruf kecil otomatis dibesarkan), unik. `slug` dibuat otomatis dari nama. Respons **201** berbentuk sama dengan `GET /admin/tenants/{id}`.

#### `PATCH /admin/tenants/{id}` 🔒 Pengelola
Ubah sebagian field di atas dan/atau `is_active`. Aturan: `full_threshold` harus > `busy_threshold` (dicek juga bila hanya satu yang dikirim). Menonaktifkan tenant menyembunyikannya dari katalog dan **mencabut token login semua stafnya**. Staf mendapat **403**.

### Menu (pengelola: semua tenant; staf: tenant sendiri)

| Endpoint | Body | Respons |
|---|---|---|
| `POST /admin/tenants/{id}/menus` 🔒 | `{ "name", "description"?, "price", "is_available"? }` | 201 menu |
| `PATCH /admin/menus/{id}` 🔒 | field yang diubah | 200 menu |
| `PATCH /admin/menus/{id}/availability` 🔒 | `{ "is_available": false }` | 200 menu |
| `DELETE /admin/menus/{id}` 🔒 | – | 204 (soft delete) |

`price` bilangan bulat rupiah 100–1.000.000. Nama menu unik per tenant. Staf yang menyentuh menu/tenant lain mendapat **404**.

### Akun staf (pengelola)

| Endpoint | Body |
|---|---|
| `POST /admin/users` 🔒 | `{ "name", "username", "tenant_id", "password", "email"? }` |
| `PATCH /admin/users/{id}` 🔒 | field yang diubah, `password` baru (opsional), `is_active` |

`username` 3–50 karakter `a-z 0-9 . _ -` (disimpan huruf kecil), unik. `password` minimal 8 karakter. Mengubah kata sandi, status, tenant, atau username **mencabut semua token** akun itu. Akun pengelola tidak bisa diubah lewat endpoint ini (404).

### Antrean & status pesanan (desktop)

#### `GET /admin/orders` 🔒
| Parameter | Nilai |
|---|---|
| `scope` | `active` (bawaan): `DIBAYAR`, `DIMASAK`, `SIAP_DIAMBIL`, urut dari yang paling lama dibayar · `today`: semua pesanan hari ini, terbaru dulu |
| `tenant_id` | filter tenant (hanya pengelola; staf selalu tenant sendiri) |

```json
{
  "data": [{
    "id": 14, "order_number": "T04-012",
    "tenant": { "id": 4, "code": "T04", "name": "Ayam Geprek Mantap" },
    "type": "DINE_IN", "effective_type": "TAKEAWAY", "table": null,
    "status": "DIBAYAR", "total_amount": 35000, "estimated_minutes": 10,
    "items": [{ "id": 5, "menu_id": 1, "menu_name": "Ayam Geprek Original", "unit_price": 15000,
                "quantity": 2, "note": "level 3, tanpa timun", "subtotal": 30000 }],
    "created_at": "…", "paid_at": "…", "cooking_started_at": null, "ready_at": null, "completed_at": null,
    "late_at": "…", "is_late": false
  }],
  "meta": { "server_time": "…" }
}
```
`is_late` = pesanan `DIBAYAR`/`DIMASAK` yang sudah melewati `paid_at + 1,5 × estimated_minutes`.

#### `GET /admin/orders/{id}` 🔒
Detail satu pesanan. Pesanan tenant lain → **404**.

#### `PATCH /admin/orders/{id}/status` 🔒 Staf tenant
```json
{ "status": "DIMASAK" }
```
Nilai yang diterima: `DIMASAK` ("Mulai Masak"), `SIAP_DIAMBIL` ("Siap Diambil"), `SELESAI` ("Sudah Diambil"). Transisi yang melompat (mis. `DIBAYAR → SELESAI`) atau pesanan belum dibayar → **409**. Mengirim status yang sama dua kali → 200 tanpa perubahan. Pengelola → **403**; staf tenant lain → **404**.

### Checkout & status (web pelanggan)

#### `POST /public/orders`
Header wajib `X-Customer-Session`. Rate limit tambahan: 10 checkout/menit per sesi.
```json
{
  "tenant_id": 4,
  "type": "TAKEAWAY",
  "idempotency_key": "9b1d…-uuid",
  "items": [
    { "menu_id": 1, "quantity": 2, "note": "level 3" },
    { "menu_id": 4, "quantity": 1 }
  ]
}
```
- Harga, nama menu, dan total **dihitung server**; field harga dari klien diabaikan.
- Maks. 20 baris, jumlah 1–20 per baris, catatan ≤ 200 karakter, `menu_id` tidak boleh berulang.
- Semua menu harus milik `tenant_id` dan tersedia; jika tidak → **422** dengan error di `items.{i}.menu_id`. Tenant nonaktif → **422** (`tenant_id`).
- `idempotency_key` sama dari sesi yang sama → **200** dengan pesanan yang sudah ada (bukan pesanan baru). Dari sesi lain → **409**.

Respons **201**:
```json
{
  "data": {
    "public_token": "3f0c…", "order_number": "T04-013",
    "tenant": { "code": "T04", "name": "Ayam Geprek Mantap", "slug": "ayam-geprek-mantap" },
    "type": "TAKEAWAY", "effective_type": "TAKEAWAY", "table_number": null,
    "status": "MENUNGGU_BAYAR", "total_amount": 35000, "estimated_minutes": 10,
    "items": [ … ], "created_at": "…", "paid_at": null, "ready_at": null, "completed_at": null
  }
}
```

#### `GET /public/orders/{public_token}`
Status pesanan untuk halaman pelanggan (bentuk sama). Token bukan UUID atau tidak ada → **404**. Tidak memuat ID sesi maupun kunci idempotensi.

### Perintah konsol (khusus pengembangan)

`php artisan kantin:simulasi-bayar {nomor|public_token}` atau `--semua` — **SIMULASI pembayaran, bukan pembayaran nyata**. Sejak Tahap 3 perintah ini membuat QR sandbox lalu memproses notifikasi bertanda tangan lewat jalur webhook yang sama (lihat Tahap 3). Hanya untuk tenant ber-penyedia `sandbox` dan `APP_ENV=local`.

---

## Tahap 3 — integrasi

### Konfigurasi klien

#### `GET /public/config`
Dipakai web pelanggan, layar antrean, dan aplikasi desktop untuk mengetahui alamat WebSocket dan kunci Web Push. Tidak memuat rahasia apa pun.

```json
{ "data": {
  "payment":  { "provider": "sandbox", "sandbox": true },
  "realtime": { "key": "kantin-key", "host": "192.168.1.10", "port": 8080, "scheme": "http" },
  "push":     { "vapid_public_key": "BEl62i…" },
  "customer_url": "http://192.168.1.10:5174"
} }
```

`realtime` bernilai `null` bila `BROADCAST_CONNECTION` bukan `reverb` (klien memakai polling saja); `push` bernilai `null` bila kunci VAPID belum dibuat (`php artisan kantin:vapid`).

### Pembayaran QRIS dinamis (web pelanggan)

Penyedia ditentukan per tenant (`tenants.payment_provider`) atau bawaan `PAYMENT_PROVIDER`:

| Penyedia | Keterangan |
|---|---|
| `sandbox` | **SIMULATOR LOKAL — bukan pembayaran nyata.** QR berisi teks `SANDBOX-KANTIN|…` yang tidak bisa dibayar dengan aplikasi apa pun. Respons memuat `sandbox: true` dan `sandbox_label`. |
| `midtrans` | Midtrans Core API, `payment_type: qris`. Sandbox Midtrans bila `MIDTRANS_PRODUCTION=false`. Server key per tenant (terenkripsi) atau `MIDTRANS_SERVER_KEY`. |

#### `POST /public/orders/{public_token}/payments`
Ambil QR yang masih berlaku, atau buat QR baru. Pesanan harus `MENUNGGU_BAYAR`.

- QR berlaku dipakai ulang bila sisa waktunya > 30 detik (aman dipanggil berulang).
- Bila QR lama sudah/hampir habis, server **menanyakan status QR lama ke penyedia dulu**. Jika ternyata sudah dibayar, pesanan langsung `DIBAYAR` dan respons berisi pembayaran berstatus `BERHASIL` (tidak ada QR baru). Jika masih menunggu, QR lama **dibatalkan di penyedia** sebelum QR baru dibuat, agar pelanggan tidak membayar dua kali.
- Lewat batas `PAYMENT_ORDER_WINDOW_MINUTES` (bawaan 30) sejak pesanan dibuat → pesanan `KEDALUWARSA`, **409**.

```json
{ "data": {
  "reference": "KNT-T01-007-20261207-K3P9QZ", "provider": "sandbox",
  "sandbox": true, "sandbox_label": "SANDBOX LOKAL - bukan pembayaran nyata",
  "amount": 30000, "status": "PENDING",
  "qr_string": "SANDBOX-KANTIN|KNT-T01-007-20261207-K3P9QZ|30000", "qr_image_url": null,
  "expires_at": "2026-12-07T03:15:00+00:00", "paid_at": null
} }
```

Galat: **409** pesanan tidak menunggu pembayaran / batas waktu habis; **502** penyedia gagal (percobaan dicatat `GAGAL`); **503** server key Midtrans belum diatur.

#### `POST /public/orders/{public_token}/payments/check`
Tombol "Saya sudah bayar". Status **ditanyakan langsung ke penyedia** (bukan dipercaya dari klien), lalu diterapkan. Respons: `{ "data": { "order": {…}, "payment": {…} | null } }`.

#### `POST /public/orders/{public_token}/cancel`
Batalkan pesanan yang belum dibayar. Wajib header `X-Customer-Session` milik pembuat pesanan (sesi lain → **403**). QR yang masih menunggu dibatalkan di penyedia; bila ternyata sudah dibayar, pesanan diteruskan (tidak dibatalkan). Pesanan yang sudah dibayar → **409**.

#### `POST /public/sandbox/payments/{reference}/pay`
**SIMULASI pembayaran sandbox — bukan pembayaran nyata.** Hanya aktif bila `APP_ENV` = `local`/`testing` (selain itu **404**) dan hanya untuk transaksi penyedia `sandbox`. Membuat notifikasi bertanda tangan HMAC lalu memprosesnya lewat jalur webhook yang sama (verifikasi tanda tangan, anti-ganda).

### Webhook penyedia

#### `POST /webhooks/payments/{provider}` (`sandbox` | `midtrans`)
Rate limit 300/menit per IP. Untuk Midtrans, isi *Payment Notification URL* di dashboard Midtrans dengan `https://<domain-publik>/api/v1/webhooks/payments/midtrans` (saat pengembangan lokal butuh tunnel HTTPS, mis. ngrok/Cloudflare Tunnel).

Urutan proses (`PaymentService::handleNotification`):

1. Cari transaksi dari `order_id` (= `merchant_reference`); tidak dikenal → **404**.
2. Verifikasi tanda tangan: Midtrans `SHA512(order_id + status_code + gross_amount + server_key)` memakai server key tenant pemilik transaksi; sandbox memakai HMAC dari `APP_KEY`. Tidak valid → dicatat (`signature_valid = false`, kunci acak agar tidak bisa "mengklaim" event asli) lalu **403**.
3. Catat di `payment_webhook_events` dengan kunci unik `(provider, event_key)`; notifikasi yang sama dikirim ulang → `{"status": "duplicate"}` tanpa diproses lagi.
4. Nominal harus sama dengan nominal transaksi; berbeda → `{"status": "ignored"}`.
5. Terapkan status: `settlement`/`capture` → `BERHASIL` → pesanan `DIBAYAR` (event WebSocket ke staf); `expire` → `KEDALUWARSA`; `cancel` → `DIBATALKAN`; `deny`/`failure` → `GAGAL`. Status `BERHASIL` tidak pernah diturunkan.
6. Uang masuk setelah pesanan sudah `KEDALUWARSA`/`DIBATALKAN` → pesanan **tidak** dibuka lagi; transaksi ditandai `needs_refund` di halaman Pembayaran desktop untuk pengembalian dana manual.

Respons sukses: `{"status": "processed" | "duplicate" | "ignored"}` (HTTP 200).

Rekonsiliasi: `php artisan kantin:sinkron-pembayaran` (dijadwalkan tiap menit lewat `schedule:work`) mengecek transaksi `PENDING` ke penyedia dan menutup pesanan yang melewati batas waktu bayar — cadangan bila webhook tidak sampai.

### Meja & QR

#### `GET /public/tables/{qr_token}`
`{ "data": { "number": "M07" } }`. Meja nonaktif / token tidak dikenal → **404**.

#### `POST /public/orders/{public_token}/table`
Body `{ "qr_token": "…" }`. Wajib `X-Customer-Session` pemilik pesanan (**403** bila bukan). Status harus `MENUNGGU_BAYAR`…`SIAP_DIAMBIL` (selain itu **409**). Pesanan menjadi `DINE_IN` dengan meja tersebut.

`POST /public/orders` juga menerima `table_token` (QR meja yang sudah dipindai sebelum memesan) → pesanan langsung `DINE_IN` di meja itu. Token tidak dikenal → **422** dengan `errors.table_token`.

#### Admin (pengelola) 🔒

| Endpoint | Keterangan |
|---|---|
| `GET /admin/tables` | daftar meja + `qr_url`; `meta.catalog_url` untuk QR katalog |
| `POST /admin/tables` | `{ "number": "A01", "is_active": true }`; nomor: huruf besar/angka/`-`, maks. 10, unik |
| `PATCH /admin/tables/{id}` | ubah nomor / aktif |
| `POST /admin/tables/{id}/regenerate-qr` | token baru; QR lama langsung tidak berlaku |

### Pembayaran (pengelola) 🔒

| Endpoint | Keterangan |
|---|---|
| `GET /admin/payments?date=YYYY-MM-DD&status=&tenant_id=` | transaksi per hari (zona `KANTIN_TIMEZONE`), maks. 500; memuat `provider_reference`, `failure_reason`, `needs_refund` |
| `POST /admin/payments/{id}/check` | cek status transaksi `PENDING` ke penyedia |

Pengaturan merchant per tenant lewat `PATCH /admin/tenants/{id}`: `payment_provider` (`null` = bawaan server, `sandbox`, `midtrans`), `payment_merchant_id`, `payment_server_key` (**hanya tulis**; `null`/kosong = hapus). Respons tenant hanya memuat `payment.has_credentials`, tidak pernah kuncinya.

### WebSocket (Laravel Reverb, protokol Pusher)

Alamat: `ws://<REVERB_HOST>:<REVERB_PORT>/app/<REVERB_APP_KEY>?protocol=7`. Isi event sengaja ringkas; klien memuat ulang detail lewat REST.

| Kanal | Jenis | Event | Data |
|---|---|---|---|
| `private-tenant.{id}` | privat: `POST /api/broadcasting/auth` (Bearer token; staf hanya tenantnya, pengelola semua) | `order.changed` | `order_id, order_number, tenant_id, status, table_number, updated_at` |
| `order.{public_token}` | publik (token tak tertebak) | `order.changed` | sama |
| `queue-board` | publik | `order.changed` | sama |
| `tenant-load` | publik | `tenant.load` | `tenant_id, load{status, active_orders, estimated_minutes}` |

Event dikirim setelah transaksi DB selesai. Bila Reverb mati, pesanan tetap tersimpan (galat siaran hanya dicatat di log) dan klien jatuh ke polling.

### Web Push

#### `POST /public/push-subscriptions`
Body = `PushSubscription.toJSON()` browser + `content_encoding`:

```json
{ "endpoint": "https://fcm.googleapis.com/fcm/send/…", "keys": { "p256dh": "…", "auth": "…" }, "content_encoding": "aes128gcm" }
```

Terikat ke `X-Customer-Session`. Endpoint wajib HTTPS dan host-nya harus layanan push browser (`*.googleapis.com`, `*.mozilla.com`, `*.notify.windows.com`, `*.push.apple.com`) — mencegah server dipakai mengirim request ke alamat sembarang. **201** baru / **200** diperbarui.

Saat staf menekan "Siap Diambil", job `SendOrderReadyPush` (antrean `queue:work`) mengirim `{title, body, url: "/pesanan/{token}", tag}` ke semua langganan sesi tersebut dan mencatat hasilnya di `notifications` (`TERKIRIM`/`GAGAL`); langganan yang kedaluwarsa (404/410) dihapus.

### Layar antrean publik

#### `GET /public/queue-board`
Tenant aktif beserta nomor pesanan hari ini yang `DIMASAK` dan `SIAP_DIAMBIL` (tanpa nama pelanggan maupun isi pesanan).

```json
{ "data": [ { "tenant": { "id": 1, "code": "T01", "name": "…" },
              "cooking": [ { "order_number": "T01-008", "table_number": null } ],
              "ready":   [ { "order_number": "T01-007", "table_number": "M07" } ] } ],
  "meta": { "generated_at": "…" } }
```

### Perintah konsol Tahap 3

| Perintah | Kegunaan |
|---|---|
| `php artisan kantin:vapid [--show]` | buat pasangan kunci VAPID dan tulis ke `.env` |
| `php artisan kantin:sinkron-pembayaran` | rekonsiliasi transaksi `PENDING` (otomatis tiap menit) |
| `php artisan kantin:simulasi-bayar {nomor} \| --semua` | **SIMULASI** pembayaran untuk tenant ber-penyedia `sandbox`, lewat jalur webhook; hanya `APP_ENV=local` |

---

## Tahap 4 — laporan operasional 🔒

Pengelola melihat semua tenant (opsional `tenant_id`); staf otomatis hanya tenantnya (`tenant_id` tenant lain → **404**). Rentang maks. **92 hari**; tanggal = tanggal lokal kantin (`KANTIN_TIMEZONE`).

#### `GET /admin/reports?from=YYYY-MM-DD&to=YYYY-MM-DD[&tenant_id=]`

```json
{ "data": {
  "period": { "from": "2026-12-01", "to": "2026-12-07", "days": 7, "timezone": "Asia/Jakarta" },
  "totals": {
    "total_orders": 812, "paid_orders": 760, "completed_orders": 741, "cancelled_orders": 12, "expired_orders": 40,
    "total_revenue": 13250000, "average_order_value": 17434,
    "processed_orders": 752, "avg_processing_seconds": 486, "median_processing_seconds": 420,
    "busiest_hour": 12, "hourly_orders": [0, 0, 0, 0, 0, 0, 0, 14, 52, 61, 88, 120, 171, 96, …]
  },
  "tenants":      [ { "tenant": { "id": 1, "code": "T01", "name": "…", "is_active": true }, …metrik sama… } ],
  "daily":        [ { "date": "2026-12-01", …metrik sama… } ],
  "tenant_daily": [ { "date": "2026-12-01", "tenant": { … }, …metrik sama… } ]
} }
```

| Metrik | Definisi |
|---|---|
| `total_orders` | semua pesanan yang dibuat pada tanggal tersebut |
| `paid_orders` | lunas dan tidak ditutup: `DIBAYAR`, `DIMASAK`, `SIAP_DIAMBIL`, `SELESAI` |
| `total_revenue` | jumlah `total_amount` pesanan lunas (pembayaran terlambat atas pesanan `KEDALUWARSA`/`DIBATALKAN` tidak dihitung karena harus dikembalikan) |
| `avg_/median_processing_seconds` | `ready_at − paid_at`; `null` bila belum ada pesanan yang siap |
| `hourly_orders`, `busiest_hour` | pesanan lunas per jam pembayaran (waktu kantin); `busiest_hour` `null` bila kosong |

#### `GET /admin/reports/export?from=&to=&tenant_id=&type=tenant|daily|hourly`
File CSV untuk Excel: UTF-8 dengan BOM, pemisah `;`, menit memakai koma desimal. `tenant` = ringkasan per tenant + baris *SEMUA TENANT*; `daily` = per tenant per hari; `hourly` = jumlah pesanan lunas per jam per tenant.

### Arsip rekap harian

`php artisan kantin:rekap-harian [--tanggal=|--dari= --sampai=]` menyimpan metrik harian per tenant ke tabel `operational_reports` (idempoten). Dijadwalkan otomatis pukul 00.15 untuk kemarin dan kemarin lusa.

### Perintah server lain

| Perintah | Kegunaan |
|---|---|
| `php artisan kantin:cek-kesiapan` | memeriksa APP_KEY/debug, database & migrasi, akun pengelola, Reverb, VAPID, HTTPS, penyedia pembayaran; keluar dengan kode 1 bila ada GAGAL |
| `php artisan kantin:ganti-sandi {username}` | ganti kata sandi akun dan cabut semua sesi loginnya |
