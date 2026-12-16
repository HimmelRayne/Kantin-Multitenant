<?php

namespace App\Enums;

enum NotificationStatus: string
{
    case PENDING = 'PENDING';
    case TERKIRIM = 'TERKIRIM';
    case GAGAL = 'GAGAL';
}
