<?php

/*
| Pesan validasi Bahasa Indonesia untuk aturan yang dipakai aplikasi.
| Aturan yang tidak tercantum otomatis memakai bahasa Inggris (APP_FALLBACK_LOCALE=en).
*/

return [
    'accepted' => ':attribute harus disetujui.',
    'array' => ':attribute harus berupa daftar.',
    'boolean' => ':attribute harus bernilai benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'different' => ':attribute dan :other harus berbeda.',
    'distinct' => ':attribute memiliki nilai duplikat.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'exists' => ':attribute yang dipilih tidak valid.',
    'gt' => [
        'numeric' => ':attribute harus lebih besar dari :value.',
    ],
    'in' => ':attribute yang dipilih tidak valid.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'max' => [
        'array' => ':attribute maksimal berisi :max item.',
        'numeric' => ':attribute maksimal :max.',
        'string' => ':attribute maksimal :max karakter.',
    ],
    'min' => [
        'array' => ':attribute minimal berisi :min item.',
        'numeric' => ':attribute minimal :min.',
        'string' => ':attribute minimal :min karakter.',
    ],
    'numeric' => ':attribute harus berupa angka.',
    'prohibited' => ':attribute tidak boleh diisi.',
    'required' => ':attribute wajib diisi.',
    'required_if' => ':attribute wajib diisi bila :other bernilai :value.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah digunakan.',
    'uuid' => ':attribute harus berupa UUID yang valid.',

    'attributes' => [
        'name' => 'nama',
        'password' => 'kata sandi',
        'price' => 'harga',
        'quantity' => 'jumlah',
        'note' => 'catatan',
        'type' => 'tipe pesanan',
        'busy_threshold' => 'ambang Ramai',
        'full_threshold' => 'ambang Penuh',
    ],
];
