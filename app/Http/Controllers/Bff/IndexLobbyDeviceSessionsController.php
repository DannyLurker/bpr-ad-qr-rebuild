<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\ListLobbyDeviceSessionsRequest;
use App\Services\Settings\Data\LobbyDeviceSessionData;
use App\Services\Settings\LobbyDeviceSessionService;
use Illuminate\Http\JsonResponse;

final class IndexLobbyDeviceSessionsController extends Controller
{
    public function __construct(
        private readonly LobbyDeviceSessionService $sessionService,
    ) {}

    public function __invoke(ListLobbyDeviceSessionsRequest $request): JsonResponse
    {
        $page = (int) ($request->validated()['page'] ?? 1);
        $result = $this->sessionService->list($page);

        return $this->apiSuccess(
            data: [
                'active_sessions' => array_map(
                    fn (LobbyDeviceSessionData $session): array => $session->toArray(),
                    $result['active_sessions'],
                ),
                'recent_sessions' => array_map(
                    fn (LobbyDeviceSessionData $session): array => $session->toArray(),
                    $result['recent_sessions'],
                ),
            ],
            message: 'Sesi kios berhasil dimuat.',
            meta: ['pagination' => $result['pagination']],
        )->header('Cache-Control', 'no-store, private');
    }
}
