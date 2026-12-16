<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Tenant '.fake()->unique()->company();

        return [
            'code' => 'X'.fake()->unique()->numerify('###'),
            'name' => Str::limit($name, 100, ''),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'description' => fake()->sentence(6),
            'is_active' => true,
            'busy_threshold' => 5,
            'full_threshold' => 10,
            'default_estimate_minutes' => 10,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
