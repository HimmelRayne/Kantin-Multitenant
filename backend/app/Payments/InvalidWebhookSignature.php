<?php

namespace App\Payments;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class InvalidWebhookSignature extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => 'Tanda tangan webhook tidak valid.'], 403);
    }
}
