<?php

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Enums\RoleCode;
use App\Http\Responses\ApiEnvelope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public const REVOKED_ATTRIBUTE = 'auth.revoked_inactive';

    /**
     * Invalidate the session of a deactivated, deleted, or roleless account.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $this->isExempt($request)) {
            return $next($request);
        }

        if ($user->is_active && ! $user->trashed() && $user->role?->code instanceof RoleCode) {
            return $next($request);
        }

        $request->attributes->set(self::REVOKED_ATTRIBUTE, true);

        Auth::guard(config('fortify.guard', 'web'))->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->is('bff/*')) {
            return ApiEnvelope::error(ApiErrorCode::Unauthenticated, request: $request);
        }

        return redirect()->route('login');
    }

    /**
     * Keep logout and the health endpoint reachable for an invalid session.
     */
    private function isExempt(Request $request): bool
    {
        return $request->routeIs('logout') || $request->is('up');
    }
}
