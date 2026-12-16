# Panduan Pengguna

## Pelanggan

1. **Pindai QR "Pesan di sini"** dengan kamera HP. Tidak perlu membuat akun atau memasang aplikasi.
2. **Pilih tenant.** Label *Lancar / Ramai / Penuh* dan perkiraan waktu tunggu membantu memilih; tenant Penuh tetap bisa dipesan.
3. **Tambah menu** dan catatan (mis. "tidak pedas"). Satu pesanan hanya dari satu tenant.
4. **Keranjang** → pilih *Makan di tempat* atau *Bawa pulang* → **Pesan**.
5. **Bayar QRIS**: buka aplikasi e-wallet/m-banking, pindai QR di layar, bayar sesuai nominal. Halaman berubah sendiri setelah pembayaran diterima. QR berlaku 15 menit; bila habis tekan **Buat QR baru**.
6. **Makan di tempat?** Setelah duduk, pindai **QR di meja** agar nomor meja tercatat.
7. **Tunggu nomor dipanggil.** Tekan **Aktifkan notifikasi** agar HP berbunyi saat pesanan siap, walau halaman ditutup. Nomor juga tampil di **layar antrean** di area makan.
8. **Ambil pesanan sendiri** di tenant dan tunjukkan nomor pesanan.

> iPhone/iPad: notifikasi hanya di iOS 16.4+ setelah situs ditambahkan ke Layar Utama (Bagikan → *Tambah ke Layar Utama*) dan dibuka dari ikon itu.

## Staf tenant (aplikasi Kantin Admin)

**Masuk:** buka *Kantin Admin* → username & kata sandi dari pengelola. Biarkan aplikasi terbuka selama jam operasional; tidak perlu menekan *Muat ulang*.

**Antrean Pesanan** — tiga kolom, pesanan terlama di atas:

| Kolom | Tombol | Kapan ditekan |
|---|---|---|
| **Baru** | **Mulai Masak** | Saat mulai menyiapkan pesanan |
| **Dimasak** | **Siap Diambil** | Saat makanan siap di meja pengambilan. Pelanggan langsung menerima notifikasi dan nomornya tampil di layar antrean |
| **Siap Diambil** | **Sudah Diambil** | Setelah mencocokkan nomor di HP pelanggan (ada konfirmasi) |

- Pesanan baru memunculkan jendela kecil di pojok layar, bunyi, dan kedipan di taskbar.
- Kartu **berbingkai merah** = sudah melewati 1,5× perkiraan waktu; dahulukan.
- *Makan di tempat · Meja M07* menunjukkan meja pelanggan; *Meja belum ditautkan* berarti pelanggan dipanggil lewat layar antrean.
- Header **● Real-time tersambung** = pesanan muncul seketika. Bila tertulis *Pembaruan berkala*, antrean tetap diperbarui tiap 10 detik; laporkan ke pengelola bila berlangsung lama.

**Menu & Ketersediaan:** pilih menu → **Tandai habis** saat stok habis (langsung tidak bisa dipesan), **Tandai tersedia** saat ada lagi. Harga dapat diubah lewat **Ubah**.

**Laporan:** jumlah pesanan, pendapatan, waktu proses, dan jam tersibuk tenant sendiri.

## Pengelola kantin

| Halaman | Kegunaan |
|---|---|
| Dashboard | Status beban & pesanan aktif semua tenant (diperbarui seketika) |
| Menu & Ketersediaan | Kelola menu tenant mana pun |
| Tenant | Tambah/ubah/nonaktifkan tenant; ambang *Ramai* dan *Penuh*; tombol **Pembayaran** untuk penyedia QRIS dan server key Midtrans tenant (disimpan terenkripsi, tidak pernah ditampilkan lagi) |
| Akun Staf | Buat akun per tenant, reset kata sandi, nonaktifkan (staf langsung keluar) |
| Meja & QR | Tambah meja, **Cetak semua QR** (lembar A4 berisi QR katalog + QR meja), **Buat ulang QR** bila QR meja rusak/disalahgunakan |
| Pembayaran | Transaksi per hari; **Cek status ke penyedia**; baris merah *perlu pengembalian dana* = uang masuk setelah pesanan kedaluwarsa/dibatalkan → kembalikan lewat dashboard penyedia |
| Laporan | Rentang tanggal (maks. 92 hari): per tenant, per hari, grafik per jam, rata-rata & median waktu proses, jam tersibuk. **Ekspor CSV** (ringkasan per tenant / per tenant per hari / per jam) untuk dibuka di Excel |

Definisi di laporan:

- **Lunas** = pesanan yang dibayar dan tidak dibatalkan/kedaluwarsa; **Pendapatan** dihitung dari pesanan lunas saja.
- **Waktu proses** = dari pembayaran diterima sampai staf menekan *Siap Diambil*.
- **Jam tersibuk** = jam dengan pesanan lunas terbanyak (waktu kantin, WIB).

**Pengaturan server** (halaman login): ubah alamat server bila komputer server berganti IP/domain. Tombol *Uji & simpan* memastikan server dapat dihubungi.

## Layar antrean publik

Buka `https://<alamat-kantin>/antrean` di browser monitor area makan, tekan **F11** (layar penuh). Halaman memperbarui diri sendiri; nomor yang baru siap berkedip 15 detik. Bila listrik/jaringan padam, cukup buka kembali alamat tersebut.

## Bantuan cepat

| Masalah | Solusi |
|---|---|
| Pelanggan sudah bayar tapi status belum berubah | Minta pelanggan menekan *Saya sudah bayar — cek status*; pengelola dapat memakai *Cek status ke penyedia* di halaman Pembayaran |
| Staf lupa kata sandi | Pengelola: Akun Staf → Ubah → isi kata sandi baru |
| Pengelola lupa kata sandi | Teknisi server: `php artisan kantin:ganti-sandi pengelola` |
| Aplikasi desktop "Tidak dapat terhubung ke server" | Periksa jaringan; halaman login → Pengaturan server → *Uji & simpan* |
| Notifikasi HP tidak muncul | Pastikan izin notifikasi browser diizinkan; layar antrean & halaman status tetap berfungsi sebagai cadangan |
