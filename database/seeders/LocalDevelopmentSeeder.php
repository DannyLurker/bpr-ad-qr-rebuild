<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Models\LobbyDevice;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class LocalDevelopmentSeeder extends Seeder
{
    /**
     * Seed local/testing sample accounts when explicitly enabled via config.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || ! (bool) config('bpr.seed.dev_samples')) {
            return;
        }

        $adminRole = Role::query()->firstOrCreate(
            ['code' => RoleCode::Admin->value],
            [
                'name' => RoleCode::Admin->label(),
                'description' => RoleCode::Admin->description(),
            ],
        );

        $lobbyRole = Role::query()->firstOrCreate(
            ['code' => RoleCode::LobbyDevice->value],
            [
                'name' => RoleCode::LobbyDevice->label(),
                'description' => RoleCode::LobbyDevice->description(),
            ],
        );

        User::withTrashed()->firstOrCreate(
            ['email' => 'admin@bprad.local'],
            [
                'role_id' => $adminRole->id,
                'name' => 'Admin Operasional',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
                'must_change_password' => false,
            ],
        );

        $lobbyUserMain = User::withTrashed()->firstOrCreate(
            ['email' => 'lobby-main@bprad.local'],
            [
                'role_id' => $lobbyRole->id,
                'name' => 'Kios Lobi Utama',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
                'must_change_password' => false,
            ],
        );

        $lobbyUserBranch = User::withTrashed()->firstOrCreate(
            ['email' => 'lobby-branch@bprad.local'],
            [
                'role_id' => $lobbyRole->id,
                'name' => 'Kios Lobi Cabang',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
                'must_change_password' => false,
            ],
        );

        LobbyDevice::withTrashed()->firstOrCreate(
            ['device_code' => 'LOBBY-01'],
            [
                'user_id' => $lobbyUserMain->id,
                'device_name' => 'Kios Lobi Utama',
                'location' => 'Lobi Utama',
                'is_active' => true,
            ],
        );

        LobbyDevice::withTrashed()->firstOrCreate(
            ['device_code' => 'LOBBY-02'],
            [
                'user_id' => $lobbyUserBranch->id,
                'device_name' => 'Kios Lobi Cabang',
                'location' => 'Lobi Cabang',
                'is_active' => true,
            ],
        );
    }
}
