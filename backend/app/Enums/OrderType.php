<?php

namespace App\Enums;

/**
 * Enumerasi "TipePesanan".
 */
enum OrderType: string
{
    case DINE_IN = 'DINE_IN';
    case TAKEAWAY = 'TAKEAWAY';
}
