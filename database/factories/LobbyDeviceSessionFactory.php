<?php

namespace Database\Factories;

use App\Enums\TerminationReason;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LobbyDeviceSession>
 */
class LobbyDeviceSessionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lobby_device_id' => LobbyDevice::factory(),
            'user_id' => function (array $attributes): int {
                $device = $attributes['lobby_device_id'];

                if ($device instanceof LobbyDevice) {
                    return $device->user_id;
                }

                /** @var LobbyDevice $resolved */
                $resolved = LobbyDevice::query()->findOrFail($device);

                return $resolved->user_id;
            },
            'session_id' => (string) Str::uuid(),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'started_at' => now(),
            'last_activity_at' => now(),
            'ended_at' => null,
            'termination_reason' => null,
            'terminated_by' => null,
        ];
    }

    /**
     * Mark the session as terminated with the given reason.
     */
    public function terminated(
        TerminationReason $reason = TerminationReason::RemoteAdmin,
        ?User $terminatedBy = null,
    ): static {
        return $this->state(fn (array $attributes): array => [
            'ended_at' => now(),
            'termination_reason' => $reason,
            'terminated_by' => $terminatedBy?->id,
        ]);
    }
}
