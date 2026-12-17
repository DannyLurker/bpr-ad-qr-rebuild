<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Settings\LobbyDeviceManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DestroyLobbyDeviceController extends Controller
{
    public function __construct(
        private readonly LobbyDeviceManagementService $deviceService,
    ) {}

    public function __invoke(Request $request, LobbyDevice $lobbyDevice): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(
                code: ApiErrorCode::Unauthenticated,
            );
        }

        $this->deviceService->destroy($request, $actor, $lobbyDevice);

        return $this->apiSuccess(
            data: ['deleted' => true],
            message: 'Perangkat kios berhasil dihapus.',
        )->header('Cache-Control', 'no-store, private');
    }
}
