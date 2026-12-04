<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class InitialSuperAdminSeeder extends Seeder
{
    /**
     * Seed the initial Super Admin account if none exists yet.
     */
    public function run(): void
    {
        $superAdminRole = Role::query()->firstOrCreate(
            ['code' => RoleCode::SuperAdmin->value],
            [
                'name' => RoleCode::SuperAdmin->label(),
                'description' => RoleCode::SuperAdmin->description(),
            ],
        );

        if (User::withTrashed()->where('role_id', $superAdminRole->id)->exists()) {
            return;
        }

        $configuredPassword = config('bpr.seed.super_admin_password');
        $hasPassword = is_string($configuredPassword) && trim($configuredPassword) !== '';

        if (! $hasPassword && app()->isProduction()) {
            throw new RuntimeException(
                'SEED_SUPER_ADMIN_PASSWORD must be configured before seeding the initial Super Admin in production.',
            );
        }

        $password = $hasPassword ? $configuredPassword : 'password';

        $name = config('bpr.seed.super_admin_name', 'Super Admin');
        $email = config('bpr.seed.super_admin_email', 'superadmin@bprad.local');
        $normalizedEmail = is_string($email) && trim($email) !== ''
            ? Str::lower(trim($email))
            : 'superadmin@bprad.local';

        User::query()->create([
            'role_id' => $superAdminRole->id,
            'name' => is_string($name) && trim($name) !== '' ? trim($name) : 'Super Admin',
            'email' => $normalizedEmail,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'is_active' => true,
            'must_change_password' => (bool) config('bpr.seed.super_admin_must_change_password', true),
        ]);
    }
}
