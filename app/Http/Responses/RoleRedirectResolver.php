<?php

namespace App\Http\Responses;

use App\Enums\RoleCode;
use App\Models\User;
use Illuminate\Http\Request;

final class RoleRedirectResolver
{
    public const FORCE_PASSWORD_CHANGE_PATH = '/password/force-change';

    public const KIOSK_HOME_PATH = '/receipt-generator';

    public const STAFF_HOME_PATH = '/dashboard';

    /**
     * Resolve the role appropriate destination after a successful login.
     */
    public function resolve(Request $request): string
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password) {
            return self::FORCE_PASSWORD_CHANGE_PATH;
        }

        $intended = $request->session()->get('url.intended');

        if (is_string($intended) && $this->isCompatible($intended, $user)) {
            return $intended;
        }

        return $this->homeFor($user);
    }

    /**
     * Resolve the workspace home for the given role.
     */
    public function homeFor(?User $user): string
    {
        return $user?->role?->code === RoleCode::LobbyDevice
            ? self::KIOSK_HOME_PATH
            : self::STAFF_HOME_PATH;
    }

    /**
     * Keep intended URLs inside the workspace the role may access.
     */
    private function isCompatible(string $url, ?User $user): bool
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return false;
        }

        $allowedPrefixes = $user?->role?->code === RoleCode::LobbyDevice
            ? [self::KIOSK_HOME_PATH]
            : [self::STAFF_HOME_PATH, '/settings', '/user', '/security', '/appearance'];

        foreach ($allowedPrefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
