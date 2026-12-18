<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\TestPrintRequest;
use App\Models\User;
use App\Services\Diagnostics\DiagnosticsService;
use Illuminate\Http\JsonResponse;

final class TestPrintController extends Controller
{
    public function __construct(
        private readonly DiagnosticsService $diagnosticsService,
    ) {}

    public function __invoke(TestPrintRequest $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->diagnosticsService->testPrint(
            $request->integer('lobby_device_id'),
            $request,
            $actor,
        );

        if (! $result['printed']) {
            return $this->apiError(
                ApiErrorCode::BadGateway,
                message: $result['uncertain']
                    ? 'Slip uji mungkin sudah tercetak sebagian. Periksa printer sebelum mencoba lagi.'
                    : 'Slip uji tidak dapat dikirim ke printer. Periksa printer sebelum mencoba lagi.',
                status: 502,
                meta: [
                    'code' => $result['code'],
                    'uncertain' => $result['uncertain'],
                    'bytes_written' => $result['bytes_written'],
                    'latency_ms' => $result['latency_ms'],
                ],
            );
        }

        return $this->apiSuccess(
            data: [
                'printed' => true,
                'code' => $result['code'],
                'bytes_written' => $result['bytes_written'],
                'latency_ms' => $result['latency_ms'],
                'device_code' => $result['device_code'],
                'printer_address' => $result['printer_address'],
                'checked_at' => $result['checked_at'],
            ],
            message: 'Slip uji berhasil dikirim ke printer.',
        );
    }
}
