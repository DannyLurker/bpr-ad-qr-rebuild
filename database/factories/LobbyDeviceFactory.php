<?php

namespace Database\Factories;

use App\Models\LobbyDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LobbyDevice>
 */
class LobbyDeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->lobbyDevice(),
            'device_code' => 'LOBBY-'.fake()->unique()->numerify('###'),
            'device_name' => 'Kios Lobi '.fake()->numerify('##'),
            'location' => 'Lobi Utama',
            'is_active' => true,
            'active_session_id' => null,
            'last_ip_address' => null,
            'printer_ip' => null,
            'last_seen_at' => null,
            'created_by' => null,
        ];
    }

    /**
     * Mark the lobby device as inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * Assign an active session identifier to the lobby device.
     */
    public function withActiveSession(?string $sessionId = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'active_session_id' => $sessionId ?? (string) Str::uuid(),
            'last_ip_address' => fake()->ipv4(),
            'last_seen_at' => now(),
        ]);
    }

    /**
     * Give the lobby device its own thermal printer address.
     */
    public function withPrinterIp(string $printerIp): static
    {
        return $this->state(fn (array $attributes): array => [
            'printer_ip' => $printerIp,
        ]);
    }
}
