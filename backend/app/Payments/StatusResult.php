<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use Carbon\CarbonInterface;

/**
 * Status transaksi menurut penyedia. status = null berarti tidak diketahui / diabaikan.
 */
final readonly class StatusResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public ?PaymentStatus $status,
        public ?string $providerReference = null,
        public ?CarbonInterface $paidAt = null,
        public ?string $reason = null,
        public array $raw = [],
    ) {}

    public static function unknown(array $raw = []): self
    {
        return new self(null, raw: $raw);
    }
}
