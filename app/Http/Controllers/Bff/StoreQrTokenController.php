<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AssignRequestId;
use App\Http\Requests\Bff\StoreQrTokenRequest;
use App\Models\User;
use App\Services\Qr\Data\GenerateQrInput;
use App\Services\Qr\QrTokenService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;

class StoreQrTokenController extends Controller
{
    public function __invoke(
        StoreQrTokenRequest $request,
        QrTokenService $qrTokenService,
    ): JsonResponse {
        /** @var string $cif */
        $cif = $request->validated('cif');

        /** @var User $user */
        $user = $request->user();

        $result = $qrTokenService->generate(new GenerateQrInput(
            cif: (string) $request->validated('cif'),
            actorUserId: $user->id,
            actorRoleId: $user->role_id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: AssignRequestId::resolve($request),
        ));

        $data = [
            'code' => $result->code,
            'cif' => $result->cif,
            'qr_payload' => $result->qrPayload,
            'qr_png_data_url' => $result->qrPngDataUrl,
            'created_at' => $result->createdAt,
        ];

        Inertia::flash('toast', ['type' => 'success', 'message' => $result->created ?  'Kode QR berhasil dibuat.' : 'Kode QR sudah tersedia.']);

        return $result->created
            ? $this->apiCreated($data, 'Kode QR berhasil dibuat.')
            : $this->apiSuccess($data, 'Kode QR sudah tersedia.');
    }
}
