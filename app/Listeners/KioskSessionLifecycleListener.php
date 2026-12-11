<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Exceptions\KioskLoginRejectedException;
use App\Http\Middleware\EnsureLobbyDeviceSession;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\KioskActivityLogger;
use App\Services\Kiosk\KioskSessionService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

final readonly class KioskSessionLifecycleListener
{
    public function __construct(
        private Request $request,
        private KioskSessionService $sessionService,
        private KioskActivityLogger $activityLogger,
    ) {}

    public function handle(Login|Logout $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || $user->role?->code !== RoleCode::LobbyDevice) {
            return;
        }

        if ($event instanceof Login) {
            $this->onLogin($user);

            return;
        }

        $this->onLogout($user);
    }

    private function onLogin(User $user): void
    {
        $device = LobbyDevice::withTrashed()
            ->where('user_id', $user->getKey())
            ->first();

        if (! $device instanceof LobbyDevice) {
            $this->activityLogger->loginRejectedInactive($this->request, $user);
            $this->reject(KioskLoginRejectedException::deviceInactive());
        }

        try {
            $this->sessionService->start(
                device: $device,
                sessionId: $this->request->session()->getId(),
                ipAddress: $this->request->ip(),
                userAgent: $this->request->userAgent(),
                user: $user,
            );
        } catch (KioskLoginRejectedException $exception) {
            if ($exception->reason === 'device_inactive') {
                $this->sessionService->end($device, TerminationReason::System);
                $this->activityLogger->loginRejectedInactive($this->request, $user, $device);
            } else {
                $this->activityLogger->rejectedActive($this->request, $user, $device);
            }

            $this->reject($exception);
        }
    }

    private function onLogout(User $user): void
    {
        if ($this->request->attributes->get(EnsureLobbyDeviceSession::REVOKED_ATTRIBUTE) === true) {
            return;
        }

        $device = LobbyDevice::withTrashed()
            ->where('user_id', $user->getKey())
            ->first();

        if (! $device instanceof LobbyDevice) {
            return;
        }

        $this->sessionService->end(
            device: $device,
            reason: TerminationReason::System,
            sessionId: $this->request->session()->getId(),
        );
    }

    /**
     * Log out the rejected kiosk session and return the login form error.
     */
    private function reject(KioskLoginRejectedException $exception): never
    {
        Auth::guard(config('fortify.guard', 'web'))->logout();

        $this->request->session()->invalidate();
        $this->request->session()->regenerateToken();

        throw ValidationException::withMessages([
            Fortify::username() => [$exception->getMessage()],
        ]);
    }
}
