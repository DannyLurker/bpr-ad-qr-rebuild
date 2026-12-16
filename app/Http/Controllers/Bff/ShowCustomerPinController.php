<?php

namespace App\Http\Controllers\Bff;

use App\Http\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\Kiosk\StaffCustomerPinService;
use Illuminate\Http\JsonResponse;

final class ShowCustomerPinController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly StaffCustomerPinService $pinService,
    ) {}

    public function __invoke(string $cif): JsonResponse
    {
        $status = $this->pinService->getStatus($cif);

        return $this->apiSuccess(
            data: $status->toArray(),
            message: 'Status PIN nasabah berhasil dimuat.',
        )->header('Cache-Control', 'no-store, private');
    }
}
