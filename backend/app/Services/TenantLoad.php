<?php

namespace App\Services;

use App\Enums\LoadStatus;

/**
 * Ringkasan beban satu tenant pada satu waktu.
 */
final readonly class TenantLoad
{
    public function __construct(
        public int $tenantId,
        public int $activeOrders,
        public LoadStatus $status,
        public int $estimatedMinutes,
        public int $sampleSize,
    ) {}

    /**
     * @return array{active_orders:int,status:string,estimated_minutes:int,estimate_sample_size:int}
     */
    public function toArray(): array
    {
        return [
            'active_orders' => $this->activeOrders,
            'status' => $this->status->value,
            'estimated_minutes' => $this->estimatedMinutes,
            'estimate_sample_size' => $this->sampleSize,
        ];
    }
}
