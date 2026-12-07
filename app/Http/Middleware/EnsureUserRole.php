<?php

namespace App\Http\Middleware;

use App\Enums\RoleCode;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * Restrict the request to the roles declared on the route.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $allowedRoles = $this->resolveRoles($roles);
        $userRole = $user->role?->code;

        if (! $userRole instanceof RoleCode || ! in_array($userRole, $allowedRoles, true)) {
            abort(403);
        }

        return $next($request);
    }

    /**
     * Convert route role names into enum cases, failing loudly on typos.
     *
     * @param  array<array-key, string>  $roles
     * @return array<int, RoleCode>
     */
    private function resolveRoles(array $roles): array
    {
        if ($roles === []) {
            throw new InvalidArgumentException('The role middleware requires at least one role name.');
        }

        $allowedRoles = [];

        foreach ($roles as $role) {
            $code = RoleCode::tryFrom(trim($role));

            if ($code === null) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown role [%s] configured on the role middleware.',
                    $role,
                ));
            }

            $allowedRoles[] = $code;
        }

        return $allowedRoles;
    }
}
