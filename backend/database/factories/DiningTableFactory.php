<?php

namespace Database\Factories;

use App\Models\DiningTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiningTable>
 */
class DiningTableFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'M'.fake()->unique()->numerify('###'),
            'qr_token' => DiningTable::generateQrToken(),
            'is_active' => true,
        ];
    }
}
