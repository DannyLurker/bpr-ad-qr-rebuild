<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityLog>
 */
class ActivityLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_user_id' => User::factory(),
            'actor_role_id' => function (array $attributes): ?int {
                $actor = $attributes['actor_user_id'];

                if ($actor === null) {
                    return null;
                }

                if ($actor instanceof User) {
                    return $actor->role_id;
                }

                if (is_int($actor) || is_string($actor)) {
                    return User::query()->find($actor)?->role_id;
                }

                return null;
            },
            'lobby_device_id' => null,
            'action' => 'auth.login',
            'target_type' => null,
            'target_id' => null,
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'metadata' => ['source' => 'factory'],
            'created_at' => now(),
        ];
    }
}
