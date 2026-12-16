<?php

namespace App\Enums;

/**
 * Enumerasi "Peran" pada class diagram proposal.
 */
enum UserRole: string
{
    case PENGELOLA = 'PENGELOLA';
    case STAF_TENANT = 'STAF_TENANT';

    public function label(): string
    {
        return match ($this) {
            self::PENGELOLA => 'Pengelola Kantin',
            self::STAF_TENANT => 'Staf Tenant',
        };
    }
}
