<?php

namespace Database\Factories;

use App\Enums\RoleCode;
use App\Models\Role;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => RoleCode::Admin,
            'name' => RoleCode::Admin->label(),
            'description' => RoleCode::Admin->description(),
        ];
    }

    /**
     * Create a model or return the existing role matching the unique code.
     *
     * @param  (callable(array<string, mixed>): array<string, mixed>)|array<string, mixed>  $attributes
     * @return EloquentCollection<int, Role>|Role
     */
    public function create($attributes = [], ?Model $parent = null): EloquentCollection|Role
    {
        if (! empty($attributes)) {
            return $this->state($attributes)->create([], $parent);
        }

        $results = $this->make($attributes, $parent);

        if ($results instanceof Role) {
            $persisted = $this->firstOrCreateRole($results);
            $this->callAfterCreating(new Collection([$persisted]), $parent);

            return $persisted;
        }

        /** @var EloquentCollection<int, Role> $persistedCollection */
        $persistedCollection = new EloquentCollection(
            $results->map(fn (Role $role): Role => $this->firstOrCreateRole($role))->all(),
        );

        $this->callAfterCreating($persistedCollection, $parent);

        return $persistedCollection;
    }

    /**
     * Configure the factory for the Super Admin role.
     */
    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => RoleCode::SuperAdmin,
            'name' => RoleCode::SuperAdmin->label(),
            'description' => RoleCode::SuperAdmin->description(),
        ]);
    }

    /**
     * Configure the factory for the Admin role.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => RoleCode::Admin,
            'name' => RoleCode::Admin->label(),
            'description' => RoleCode::Admin->description(),
        ]);
    }

    /**
     * Configure the factory for the Lobby Device role.
     */
    public function lobbyDevice(): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => RoleCode::LobbyDevice,
            'name' => RoleCode::LobbyDevice->label(),
            'description' => RoleCode::LobbyDevice->description(),
        ]);
    }

    /**
     * Persist or retrieve the role using its unique code.
     */
    protected function firstOrCreateRole(Role $role): Role
    {
        $persisted = Role::query()->firstOrCreate(
            ['code' => $role->code->value],
            [
                'name' => $role->name,
                'description' => $role->description,
            ],
        );

        $this->createChildren($persisted);

        return $persisted;
    }
}
