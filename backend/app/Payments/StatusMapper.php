<?php

namespace App\Payments;

use App\Enums\PaymentStatus;

/**
 * Pemetaan transaction_status (format Midtrans; dipakai juga simulator lokal) ke StatusPembayaran.
 */
final class StatusMapper
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromTransaction(array $data): ?PaymentStatus
    {
        return match ($data['transaction_status'] ?? null) {
            'settlement' => PaymentStatus::BERHASIL,
            'capture' => ($data['fraud_status'] ?? 'accept') === 'accept' ? PaymentStatus::BERHASIL : PaymentStatus::PENDING,
            'pending' => PaymentStatus::PENDING,
            'expire' => PaymentStatus::KEDALUWARSA,
            'cancel' => PaymentStatus::DIBATALKAN,
            'deny', 'failure' => PaymentStatus::GAGAL,
            default => null,
        };
    }
}
