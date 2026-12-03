<?php

namespace Database\Factories;

use App\Models\CustomerPin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<CustomerPin>
 */
class CustomerPinFactory extends Factory
{
    /**
     * The cached hashed default PIN used by the factory.
     */
    protected static ?string $pinHash;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cif' => fake()->unique()->numerify('00####'),
            'pin_hash' => null,
            'temp_pin_hash' => static::$pinHash ??= Hash::make('123456'),
            'must_change_pin' => true,
            'failed_attempts' => 0,
            'locked_until' => null,
            'pin_changed_at' => null,
            'last_reset_by' => null,
            'last_reset_at' => now(),
        ];
    }

    /**
     * Configure the PIN in forced-change temporary PIN state.
     */
    public function temporary(): static
    {
        return $this->state(fn (array $attributes): array => [
            'pin_hash' => null,
            'temp_pin_hash' => static::$pinHash ??= Hash::make('123456'),
            'must_change_pin' => true,
            'failed_attempts' => 0,
            'locked_until' => null,
            'pin_changed_at' => null,
            'last_reset_at' => now(),
        ]);
    }

    /**
     * Configure the PIN as an active customer-set permanent PIN.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'pin_hash' => static::$pinHash ??= Hash::make('123456'),
            'temp_pin_hash' => null,
            'must_change_pin' => false,
            'failed_attempts' => 0,
            'locked_until' => null,
            'pin_changed_at' => now(),
        ]);
    }

    /**
     * Configure the PIN as temporarily locked out after failed attempts.
     */
    public function locked(int $failedAttempts = 3, int $minutes = 15): static
    {
        return $this->state(fn (array $attributes): array => [
            'failed_attempts' => $failedAttempts,
            'locked_until' => now()->addMinutes($minutes),
        ]);
    }
}
