<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Exceptions\KioskLoginRejectedException;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

final readonly class KioskSessionLifecycleListener
{
    public function __construct(
        private Request $request,
        private KioskSessionService $sessionService,
    ) {}

    public function handle(Login|Logout $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || ! $user->hasRole(RoleCode::LobbyDevice)) {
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
            throw KioskLoginRejectedException::deviceInactive();
        }

        $this->sessionService->start(
            device: $device,
            sessionId: $this->request->session()->getId(),
            ipAddress: $this->request->ip(),
            userAgent: $this->request->userAgent(),
            user: $user,
        );
    }

    private function onLogout(User $user): void
    {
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
}
