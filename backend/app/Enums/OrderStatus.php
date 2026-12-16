<?php

namespace App\Enums;

/**
 * Enumerasi "StatusPesanan" beserta aturan transisi statusnya.
 */
enum OrderStatus: string
{
    case MENUNGGU_BAYAR = 'MENUNGGU_BAYAR';
    case DIBAYAR = 'DIBAYAR';
    case DIMASAK = 'DIMASAK';
    case SIAP_DIAMBIL = 'SIAP_DIAMBIL';
    case SELESAI = 'SELESAI';
    case DIBATALKAN = 'DIBATALKAN';
    case KEDALUWARSA = 'KEDALUWARSA';

    /**
     * Status yang dihitung sebagai "pesanan aktif" untuk status beban tenant:
     * sudah dibayar dan masih dikerjakan dapur.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::DIBAYAR, self::DIMASAK];
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return array_map(fn (self $status) => $status->value, self::active());
    }

    /**
     * Transisi yang diizinkan. Dipakai oleh layanan pesanan pada Tahap 2-3.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::MENUNGGU_BAYAR => [self::DIBAYAR, self::DIBATALKAN, self::KEDALUWARSA],
            self::DIBAYAR => [self::DIMASAK],
            self::DIMASAK => [self::SIAP_DIAMBIL],
            self::SIAP_DIAMBIL => [self::SELESAI],
            self::SELESAI, self::DIBATALKAN, self::KEDALUWARSA => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
