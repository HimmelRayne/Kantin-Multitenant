<?php

namespace App\Push;

final readonly class PushResult
{
    public function __construct(
        public bool $success,
        public ?string $reason = null,
        public bool $subscriptionExpired = false,
    ) {}

    public static function ok(): self
    {
        return new self(true);
    }

    public static function failed(?string $reason, bool $expired = false): self
    {
        return new self(false, $reason, $expired);
    }
}
