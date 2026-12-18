<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\ListDiagnosticsRequest;
use App\Models\User;
use App\Services\Diagnostics\DiagnosticsService;
use Illuminate\Http\JsonResponse;

final class IndexDiagnosticsController extends Controller
{
    public function __construct(
        private readonly DiagnosticsService $diagnosticsService,
    ) {}

    public function __invoke(ListDiagnosticsRequest $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $this->apiSuccess(
            data: $this->diagnosticsService->status($request->validated(), $request, $actor),
            message: 'Status diagnostik berhasil dimuat.',
        );
    }
}
