<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AssignRequestId;
use App\Models\TokenCif;
use App\Models\User;
use App\Services\Qr\Data\GenerateQrInput;
use App\Services\Qr\QrPayloadBuilder;
use App\Services\Qr\QrPngRenderer;
use App\Services\Qr\QrSheetPdfRenderer;
use App\Services\Qr\QrTokenAuditLogger;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadQrTokenPdfController extends Controller
{
    public function __construct(
        private readonly QrPayloadBuilder $payloadBuilder,
        private readonly QrPngRenderer $pngRenderer,
        private readonly QrSheetPdfRenderer $pdfRenderer,
        private readonly QrTokenAuditLogger $auditLogger,
    ) {}

    public function __invoke(Request $request, TokenCif $code): StreamedResponse
    {
        $payload = $this->payloadBuilder->build($code->code);
        $qrPngDataUrl = $this->pngRenderer->renderDataUrl($payload);
        $pdfBinary = $this->pdfRenderer->render($qrPngDataUrl);

        /** @var User $user */
        $user = $request->user();

        $this->auditLogger->pdfDownloaded(new GenerateQrInput(
            cif: $code->customer_cif,
            actorUserId: $user->id,
            actorRoleId: $user->role_id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: AssignRequestId::resolve($request),
        ), $code->customer_cif);

        return response()->streamDownload(
            static function () use ($pdfBinary): void {
                echo $pdfBinary;
            },
            "lembar-qr-nasabah-{$code->code}.pdf",
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }
}
