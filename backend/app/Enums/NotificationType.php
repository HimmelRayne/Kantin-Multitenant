<?php

namespace App\Enums;

enum NotificationType: string
{
    case PESANAN_BARU = 'PESANAN_BARU';
    case STATUS_BERUBAH = 'STATUS_BERUBAH';
    case SIAP_DIAMBIL = 'SIAP_DIAMBIL';
    case PENGINGAT_TERLAMBAT = 'PENGINGAT_TERLAMBAT';
}
