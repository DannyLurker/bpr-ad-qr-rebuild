<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LobbyDeviceHeartbeatController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, KioskSessionService $sessionService): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->lobbyDevice instanceof LobbyDevice) {
            return $this->apiError(ApiErrorCode::Unauthenticated);
        }

        $session = $sessionService->current($user->lobbyDevice, $request->session()->getId());

        if ($session?->last_activity_at === null) {
            return $this->apiError(ApiErrorCode::Unauthenticated);
        }

        return $this->apiSuccess(
            data: [
                'status' => 'active',
                'server_time' => now()->toIso8601String(),
                'last_activity_at' => $session->last_activity_at->toIso8601String(),
            ],
            message: 'Sesi kios aktif.',
        );
    }
}
