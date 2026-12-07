<?php

namespace App\Http\Middleware;

use App\Enums\RoleCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffOnlyFortifyAccess
{
    public function __construct(
        private EnsureActiveUser $ensureActiveUser,
        private EnsurePasswordChanged $ensurePasswordChanged,
        private EnsureUserRole $ensureUserRole,
    ) {}

    /**
     * Stack the account, password, and role guards for Fortify staff endpoints.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->ensureActiveUser->handle(
            $request,
            fn (Request $activeRequest): Response => $this->ensurePasswordChanged->handle(
                $activeRequest,
                fn (Request $passwordRequest): Response => $this->ensureUserRole->handle(
                    $passwordRequest,
                    fn (Request $roleRequest): Response => $next($roleRequest),
                    RoleCode::SuperAdmin->value,
                    RoleCode::Admin->value,
                ),
            ),
        );
    }
}
