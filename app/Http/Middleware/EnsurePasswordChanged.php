<?php

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Http\Responses\ApiEnvelope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    /**
     * Force accounts with a temporary password onto the password change page.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $this->isExempt($request)) {
            return $next($request);
        }

        if ($user->must_change_password !== true) {
            return $next($request);
        }

        if ($request->is('bff/*')) {
            return ApiEnvelope::error(ApiErrorCode::Forbidden, request: $request);
        }

        return redirect()->to('/password/force-change');
    }

    /**
     * The password change page and logout stay reachable while the flag is set.
     */
    private function isExempt(Request $request): bool
    {
        return $request->routeIs(
            'password.force-change',
            'password.force-change.update',
            'logout',
            'bff.lobby-device.heartbeat',
        )
            || $request->is('password/force-change', 'password/force-change/*', 'up');
    }
}
