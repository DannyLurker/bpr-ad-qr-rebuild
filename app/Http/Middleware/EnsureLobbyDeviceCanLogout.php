<?php

namespace App\Http\Middleware;

use App\Enums\RoleCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLobbyDeviceCanLogout
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->role?->code === RoleCode::LobbyDevice && ! $user->must_change_password) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
