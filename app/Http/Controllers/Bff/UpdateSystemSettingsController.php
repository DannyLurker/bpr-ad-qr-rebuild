<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\UpdateSystemSettingsRequest;
use App\Models\User;
use App\Services\Settings\SystemSettingsService;
use Illuminate\Http\JsonResponse;

final class UpdateSystemSettingsController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
    ) {}

    public function __invoke(UpdateSystemSettingsRequest $request): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(
                code: ApiErrorCode::Unauthenticated,
            );
        }

        /** @var array{max_lobby_devices: int|string, kiosk_idle_timeout_seconds: int|string, pin_max_failed_attempts: int|string, pin_lockout_minutes: int|string} $values */
        $values = $request->validated();

        $settings = $this->settingsService->update($request, $actor, $values);

        return $this->apiSuccess(
            data: $settings->toArray(),
            message: 'Pengaturan sistem berhasil disimpan.',
        )->header('Cache-Control', 'no-store, private');
    }
}
