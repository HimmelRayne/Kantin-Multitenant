<?php

namespace App\Enums;

/**
 * Enumerasi "StatusBeban". Hanya informasi/peringatan, tidak membatasi pemesanan.
 */
enum LoadStatus: string
{
    case LANCAR = 'LANCAR';
    case RAMAI = 'RAMAI';
    case PENUH = 'PENUH';

    /**
     * @param  int  $activeOrders  jumlah pesanan aktif (DIBAYAR + DIMASAK)
     * @param  int  $busyThreshold  jumlah minimal pesanan aktif untuk RAMAI (bawaan 5)
     * @param  int  $fullThreshold  jumlah minimal pesanan aktif untuk PENUH (bawaan 10)
     */
    public static function fromActiveCount(int $activeOrders, int $busyThreshold, int $fullThreshold): self
    {
        if ($activeOrders >= $fullThreshold) {
            return self::PENUH;
        }

        if ($activeOrders >= $busyThreshold) {
            return self::RAMAI;
        }

        return self::LANCAR;
    }
}
