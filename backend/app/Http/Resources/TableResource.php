<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Meja untuk pengelola, termasuk isi QR yang dicetak.
 *
 * @mixin \App\Models\DiningTable
 */
class TableResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'is_active' => $this->is_active,
            'qr_token' => $this->qr_token,
            'qr_url' => config('kantin.customer_url').'/meja/'.$this->qr_token,
        ];
    }
}
