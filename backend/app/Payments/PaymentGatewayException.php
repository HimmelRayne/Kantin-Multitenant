<?php

namespace App\Payments;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * Kegagalan berkomunikasi dengan penyedia pembayaran atau konfigurasi belum lengkap.
 */
class PaymentGatewayException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 502, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
