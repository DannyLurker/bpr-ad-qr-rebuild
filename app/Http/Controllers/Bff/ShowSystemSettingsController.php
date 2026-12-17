<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Services\Settings\SystemSettingsService;
use Illuminate\Http\JsonResponse;

final class ShowSystemSettingsController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function __invoke(): JsonResponse
    {
        $settings = $this->settingsService->show();

        return $this->apiSuccess(
            data: $settings->toArray(),
            message: 'Pengaturan sistem berhasil dimuat.',
        )->header('Cache-Control', 'no-store, private');
    }
}
