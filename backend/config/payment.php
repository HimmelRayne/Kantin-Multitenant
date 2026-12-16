<?php

return [
    /*
    | Penyedia pembayaran bawaan bila tenant tidak mengatur sendiri:
    | - sandbox  : SIMULATOR LOKAL, bukan pembayaran nyata (untuk pengembangan/demo)
    | - midtrans : Midtrans Core API, QRIS dinamis (sandbox/production sesuai MIDTRANS_PRODUCTION)
    */
    'default' => env('PAYMENT_PROVIDER', 'sandbox'),

    // Masa berlaku satu QR (menit). Midtrans: bawaan 15 menit.
    'qris_expiry_minutes' => (int) env('PAYMENT_QRIS_EXPIRY_MINUTES', 15),

    // Batas waktu pesanan menunggu pembayaran; setelah itu pesanan KEDALUWARSA.
    'order_payment_window_minutes' => (int) env('PAYMENT_ORDER_WINDOW_MINUTES', 30),

    'midtrans' => [
        // Server key global: dipakai bila tenant belum menyimpan server key miliknya.
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'production' => (bool) env('MIDTRANS_PRODUCTION', false),
        'acquirer' => env('MIDTRANS_QRIS_ACQUIRER', 'gopay'),
        'timeout' => 15,
    ],
];
