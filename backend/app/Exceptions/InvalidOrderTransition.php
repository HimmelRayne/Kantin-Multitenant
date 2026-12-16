<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Perubahan status pesanan yang tidak sesuai alur. Dirender sebagai HTTP 409.
 */
class InvalidOrderTransition extends RuntimeException
{
    public static function make(Order $order, OrderStatus $target): self
    {
        return new self(sprintf(
            'Status pesanan %s tidak bisa diubah dari %s ke %s.',
            $order->order_number,
            $order->status->value,
            $target->value,
        ));
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
