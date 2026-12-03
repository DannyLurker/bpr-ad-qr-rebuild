<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Seed the three canonical application roles idempotently.
     */
    public function run(): void
    {
        foreach (RoleCode::cases() as $roleCode) {
            Role::query()->firstOrCreate(
                ['code' => $roleCode->value],
                [
                    'name' => $roleCode->label(),
                    'description' => $roleCode->description(),
                ],
            );
        }
    }
}
