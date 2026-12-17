<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Services\Settings\Data\LobbyDeviceData;
use App\Services\Settings\LobbyDeviceManagementService;
use Illuminate\Http\JsonResponse;

final class IndexLobbyDevicesController extends Controller
{
    public function __construct(
        private readonly LobbyDeviceManagementService $deviceService,
    ) {}

    public function __invoke(): JsonResponse
    {
        $result = $this->deviceService->list();

        return $this->apiSuccess(
            data: [
                'current_device_count' => $result['current_device_count'],
                'max_lobby_devices' => $result['max_lobby_devices'],
                'devices' => array_map(
                    fn (LobbyDeviceData $device): array => $device->toArray(),
                    $result['devices'],
                ),
            ],
            message: 'Perangkat kios berhasil dimuat.',
        )->header('Cache-Control', 'no-store, private');
    }
}
