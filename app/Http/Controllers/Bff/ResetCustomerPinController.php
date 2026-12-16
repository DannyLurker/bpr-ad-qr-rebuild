<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Kiosk\StaffCustomerPinService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class ResetCustomerPinController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly StaffCustomerPinService $pinService,
    ) {}

    public function __invoke(Request $request, string $cif): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->apiError(
                code: ApiErrorCode::Unauthenticated,
            );
        }

        try {
            $status = $this->pinService->reset($request, $actor, $cif);
        } catch (ModelNotFoundException) {
            return $this->apiError(
                code: ApiErrorCode::NotFound,
                message: 'Data PIN nasabah belum tersedia.',
                status: 404,
            );
        } catch (RuntimeException) {
            return $this->apiError(
                code: ApiErrorCode::Conflict,
                message: 'CIF tidak valid untuk pembuatan PIN sementara.',
                status: 409,
            );
        }

        return $this->apiSuccess(
            data: $status->toArray(),
            message: 'PIN nasabah berhasil direset ke PIN sementara.',
        )->header('Cache-Control', 'no-store, private');
    }
}
