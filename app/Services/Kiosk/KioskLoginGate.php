<?php

namespace App\Services\Kiosk;

use App\Exceptions\KioskLoginRejectedException;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Http\Request;

final class KioskLoginGate
{
    public function __construct(private readonly KioskActivityLogger $activityLogger) {}

    /**
     * Reject a kiosk login when its device is missing, inactive, or already locked.
     *
     * @throws KioskLoginRejectedException
     */
    public function ensureCanLogin(Request $request, User $user): void
    {
        $device = LobbyDevice::withTrashed()
            ->where('user_id', $user->getKey())
            ->first();

        if (! $device instanceof LobbyDevice || $device->trashed() || ! $device->is_active) {
            $this->activityLogger->loginRejectedInactive($request, $user, $device);

            throw KioskLoginRejectedException::deviceInactive();
        }

        $hasOpenSession = LobbyDeviceSession::query()
            ->where('lobby_device_id', $device->getKey())
            ->whereNull('ended_at')
            ->exists();

        if ($hasOpenSession) {
            $this->activityLogger->rejectedActive($request, $user, $device);

            throw KioskLoginRejectedException::deviceLocked();
        }
    }
}
