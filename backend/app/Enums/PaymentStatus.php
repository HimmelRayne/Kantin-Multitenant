<?php

namespace App\Enums;

/**
 * Enumerasi "StatusPembayaran".
 */
enum PaymentStatus: string
{
    case PENDING = 'PENDING';
    case BERHASIL = 'BERHASIL';
    case GAGAL = 'GAGAL';
    case KEDALUWARSA = 'KEDALUWARSA';
    case DIBATALKAN = 'DIBATALKAN';

    public function isFinal(): bool
    {
        return $this !== self::PENDING;
    }
}
