<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\UpdateLobbyDeviceRequest;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Settings\LobbyDeviceManagementService;
use Illuminate\Http\JsonResponse;

final class UpdateLobbyDeviceController extends Controller
{
    public function __construct(
        private readonly LobbyDeviceManagementService $deviceService,
    ) {}

    public function __invoke(UpdateLobbyDeviceRequest $request, LobbyDevice $lobbyDevice): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(
                code: ApiErrorCode::Unauthenticated,
            );
        }

        /** @var array{device_code: string, device_name: string, location?: string|null, printer_ip?: string|null, is_active: bool|string|int} $values */
        $values = $request->validated();

        $device = $this->deviceService->update($request, $actor, $lobbyDevice, $values);

        return $this->apiSuccess(
            data: $device->toArray(),
            message: 'Perangkat kios berhasil diperbarui.',
        )->header('Cache-Control', 'no-store, private');
    }
}
