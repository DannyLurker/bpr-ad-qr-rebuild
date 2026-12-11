<?php

namespace App\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Http\Responses\ApiEnvelope;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use App\Services\Kiosk\KioskActivityLogger;
use App\Services\Kiosk\KioskSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureLobbyDeviceSession
{
    public const REVOKED_ATTRIBUTE = 'kiosk.session_revoked';

    public function __construct(
        private readonly KioskSessionService $sessionService,
        private readonly KioskActivityLogger $activityLogger,
    ) {}

    /**
     * Revoke a lobby device request that does not own the current session lock.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->role?->code !== RoleCode::LobbyDevice) {
            return $next($request);
        }

        $device = LobbyDevice::withTrashed()
            ->where('user_id', $user->getKey())
            ->first();

        if (! $device instanceof LobbyDevice || $device->trashed() || ! $device->is_active) {
            if ($device instanceof LobbyDevice) {
                $this->sessionService->end($device, TerminationReason::System);
            }

            $this->activityLogger->sessionRevoked($request, $user, $device, 'device_inactive');

            return $this->revoke($request);
        }

        $sessionId = $request->session()->getId();

        if ($device->active_session_id === null || ! hash_equals($device->active_session_id, $sessionId)) {
            $this->activityLogger->sessionRevoked($request, $user, $device, 'session_mismatch');

            return $this->revoke($request);
        }

        $openSession = $this->sessionService->touch($device, $sessionId, $request->ip());

        if (! $openSession instanceof LobbyDeviceSession) {
            $this->activityLogger->sessionRevoked($request, $user, $device, 'session_missing');

            return $this->revoke($request);
        }

        return $next($request);
    }

    /**
     * End the current request session without touching the legitimate device lock.
     */
    private function revoke(Request $request): Response
    {
        $request->attributes->set(self::REVOKED_ATTRIBUTE, true);

        Auth::guard(config('fortify.guard', 'web'))->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->is('bff/*')) {
            return ApiEnvelope::error(ApiErrorCode::Unauthenticated, request: $request);
        }

        return redirect()->route('login');
    }
}
