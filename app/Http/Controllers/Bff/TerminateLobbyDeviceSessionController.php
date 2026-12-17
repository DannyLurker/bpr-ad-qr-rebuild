<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Exceptions\SessionAlreadyEndedException;
use App\Http\Controllers\Controller;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use App\Services\Settings\LobbyDeviceSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TerminateLobbyDeviceSessionController extends Controller
{
    public function __construct(
        private readonly LobbyDeviceSessionService $sessionService,
    ) {}

    public function __invoke(Request $request, LobbyDeviceSession $lobbyDeviceSession): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(
                code: ApiErrorCode::Unauthenticated,
            );
        }

        try {
            $session = $this->sessionService->terminate($request, $actor, $lobbyDeviceSession);
        } catch (SessionAlreadyEndedException) {
            return $this->apiError(
                code: ApiErrorCode::SessionAlreadyEnded,
            )->header('Cache-Control', 'no-store, private');
        }

        return $this->apiSuccess(
            data: $session->toArray(),
            message: 'Sesi kios berhasil diakhiri.',
        )->header('Cache-Control', 'no-store, private');
    }
}
