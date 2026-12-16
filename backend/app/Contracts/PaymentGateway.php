<?php

namespace App\Contracts;

use App\Models\Payment;
use App\Models\Tenant;
use App\Payments\ChargeResult;
use App\Payments\StatusResult;

/**
 * Adapter penyedia pembayaran. Logika pesanan tidak bergantung pada penyedia tertentu;
 * mengganti penyedia cukup dengan menambah kelas yang mengimplementasikan interface ini.
 */
interface PaymentGateway
{
    public function name(): string;

    /** true bila transaksi bukan uang sungguhan (sandbox penyedia atau simulator lokal). */
    public function isSandbox(): bool;

    /** Membuat QRIS dinamis untuk satu percobaan pembayaran. */
    public function createQris(Payment $payment, Tenant $tenant): ChargeResult;

    /** Menanyakan status transaksi langsung ke penyedia (tidak mempercayai redirect). */
    public function fetchStatus(Payment $payment, Tenant $tenant): StatusResult;

    /** Membatalkan transaksi yang masih menunggu pembayaran. */
    public function cancel(Payment $payment, Tenant $tenant): StatusResult;

    /** Nomor referensi (merchant_reference) dari payload webhook. */
    public function referenceFromNotification(array $payload): ?string;

    /** Verifikasi tanda tangan webhook memakai kredensial tenant pemilik transaksi. */
    public function verifyNotification(array $payload, Tenant $tenant): bool;

    public function statusFromNotification(array $payload): StatusResult;

    /** Kunci unik per kejadian webhook, untuk mencegah pemrosesan ganda. */
    public function eventKey(array $payload): string;

    /** Nominal yang tercantum di webhook (rupiah), bila ada. */
    public function amountFromNotification(array $payload): ?int;
}
