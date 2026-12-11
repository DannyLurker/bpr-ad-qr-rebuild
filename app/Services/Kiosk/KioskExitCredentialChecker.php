<?php

namespace App\Services\Kiosk;

use App\Enums\RoleCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class KioskExitCredentialChecker
{
    public function findActiveAdmin(string $email, string $password): ?User
    {
        $user = User::withTrashed()
            ->where('email', mb_strtolower(trim($email)))
            ->first();

        if (! $user instanceof User
            || $user->trashed()
            || ! $user->is_active
            || ! in_array($user->role?->code, [RoleCode::Admin, RoleCode::SuperAdmin], true)
            || ! Hash::check($password, $user->password)) {
            return null;
        }

        return $user;
    }
}
