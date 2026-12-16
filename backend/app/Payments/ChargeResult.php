<?php

namespace App\Payments;

use Carbon\CarbonInterface;

final readonly class ChargeResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public ?string $providerReference,
        public ?string $qrString,
        public ?string $qrImageUrl,
        public ?CarbonInterface $expiresAt,
        public array $raw = [],
    ) {}
}
