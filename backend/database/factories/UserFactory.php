<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => null,
            'name' => fake()->name(),
            'username' => Str::lower(fake()->unique()->userName()),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::PENGELOLA,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function pengelola(): static
    {
        return $this->state(fn () => ['role' => UserRole::PENGELOLA, 'tenant_id' => null]);
    }

    public function staf(?Tenant $tenant = null): static
    {
        return $this->state(fn () => [
            'role' => UserRole::STAF_TENANT,
            'tenant_id' => $tenant?->getKey() ?? Tenant::factory(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
