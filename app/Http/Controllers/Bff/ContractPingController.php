<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiEnvelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContractPingController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $timezone = config()->string('app.timezone', 'Asia/Jakarta');
        $requestId = ApiEnvelope::requestId($request);

        return $this->apiSuccess(
            data: [
                'status' => 'ok',
                'timezone' => $timezone,
                'request_id' => $requestId,
                'timestamp' => now($timezone)->toIso8601String(),
            ],
            message: 'Layanan BFF aktif.',
        );
    }
}
