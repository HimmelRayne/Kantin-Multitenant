<?php

return [
    /*
    | Zona waktu operasional kantin. Timestamp disimpan dalam UTC (bawaan Laravel);
    | zona ini dipakai untuk tanggal nomor pesanan harian dan laporan per jam.
    */
    'timezone' => env('KANTIN_TIMEZONE', 'Asia/Jakarta'),

    /*
    | Masa berlaku token login aplikasi desktop (jam).
    */
    'token_ttl_hours' => (int) env('KANTIN_TOKEN_TTL_HOURS', 12),

    /*
    | Jumlah pesanan terakhir yang dipakai untuk menghitung median estimasi.
    */
    'estimate_sample_size' => (int) env('KANTIN_ESTIMATE_SAMPLE_SIZE', 10),

    /*
    | Pengingat ke staf bila pesanan melewati (faktor x estimasi). Dipakai Tahap 2.
    */
    'late_reminder_factor' => (float) env('KANTIN_LATE_REMINDER_FACTOR', 1.5),

    /*
    | Nilai bawaan ambang status beban untuk tenant baru.
    */
    'default_busy_threshold' => 5,
    'default_full_threshold' => 10,

    /*
    | Kata sandi awal akun hasil seeder. Wajib diisi di luar APP_ENV=local.
    */
    'seed_default_password' => env('SEED_DEFAULT_PASSWORD'),

    /*
    | Alamat web pelanggan. Dipakai untuk isi QR katalog dan QR meja (…/meja/{token}).
    */
    'customer_url' => rtrim((string) env('KANTIN_CUSTOMER_URL', 'http://localhost:5174'), '/'),

    /*
    | Data koneksi WebSocket (Laravel Reverb) yang dibagikan ke klien lewat
    | GET /api/v1/public/config. REVERB_APP_KEY memang publik; secret tidak pernah dikirim.
    */
    'realtime' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_HOST', 'localhost'),
        'port' => (int) env('REVERB_PORT', 8080),
        'scheme' => env('REVERB_SCHEME', 'http'),
    ],

    /*
    | Web Push (VAPID). Buat kunci dengan: php artisan kantin:vapid
    */
    'push' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:admin@kantin.local'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // Endpoint langganan hanya boleh ke layanan push browser (mencegah SSRF).
        'allowed_hosts' => ['googleapis.com', 'mozilla.com', 'notify.windows.com', 'push.apple.com'],
    ],
];
