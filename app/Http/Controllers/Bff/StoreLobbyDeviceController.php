<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Exceptions\MaxLobbyDevicesReachedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\StoreLobbyDeviceRequest;
use App\Models\User;
use App\Services\Settings\LobbyDeviceManagementService;
use Illuminate\Http\JsonResponse;

final class StoreLobbyDeviceController extends Controller
{
    public function __construct(
        private readonly LobbyDeviceManagementService $deviceService,
    ) {}

    public function __invoke(StoreLobbyDeviceRequest $request): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(
                code: ApiErrorCode::Unauthenticated,
            );
        }

        /** @var array{device_code: string, device_name: string, location?: string|null, printer_ip?: string|null, is_active?: bool|string|int, email: string, password: string} $values */
        $values = $request->validated();

        try {
            $device = $this->deviceService->create($request, $actor, $values);
        } catch (MaxLobbyDevicesReachedException) {
            return $this->apiError(
                code: ApiErrorCode::MaxLobbyDevicesReached,
            )->header('Cache-Control', 'no-store, private');
        }

        return $this->apiCreated(
            data: $device->toArray(),
            message: 'Perangkat kios berhasil dibuat.',
        )->header('Cache-Control', 'no-store, private');
    }
}
