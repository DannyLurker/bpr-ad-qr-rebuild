<?php

namespace Database\Factories;

use App\Enums\RoleCode;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => fn (): int => $this->resolveRoleId(RoleCode::Admin),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'must_change_password' => false,
            'password_changed_at' => null,
            'last_login_ip' => null,
            'last_login_at' => null,
            'created_by' => null,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Assign the Super Admin role to the user.
     */
    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => fn (): int => $this->resolveRoleId(RoleCode::SuperAdmin),
        ]);
    }

    /**
     * Assign the Admin role to the user.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => fn (): int => $this->resolveRoleId(RoleCode::Admin),
        ]);
    }

    /**
     * Assign the Lobby Device role to the user.
     */
    public function lobbyDevice(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => fn (): int => $this->resolveRoleId(RoleCode::LobbyDevice),
        ]);
    }

    /**
     * Mark the user account as inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * Require the user to change their password on next login.
     */
    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes): array => [
            'must_change_password' => true,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes): array => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * Resolve or create the Role record matching the given RoleCode.
     */
    protected function resolveRoleId(RoleCode $roleCode): int
    {
        return Role::query()->firstOrCreate(
            ['code' => $roleCode->value],
            [
                'name' => $roleCode->label(),
                'description' => $roleCode->description(),
            ],
        )->id;
    }
}
