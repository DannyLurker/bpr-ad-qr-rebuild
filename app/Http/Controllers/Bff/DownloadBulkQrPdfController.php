<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AssignRequestId;
use App\Http\Requests\Bff\BulkQrPdfRequest;
use App\Models\User;
use App\Services\Qr\BulkQrPdfService;
use App\Services\Qr\QrTokenAuditLogger;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadBulkQrPdfController extends Controller
{
    public function __invoke(
        BulkQrPdfRequest $request,
        BulkQrPdfService $bulkQrPdfService,
        QrTokenAuditLogger $auditLogger,
    ): StreamedResponse {
        /** @var list<string> $cifs */
        $cifs = $request->validated('cifs');

        /** @var User $user */
        $user = $request->user();

        $result = $bulkQrPdfService->download(
            cifs: $cifs,
            actorUserId: $user->id,
            actorRoleId: $user->role_id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: AssignRequestId::resolve($request),
        );

        $requestId = AssignRequestId::resolve($request);

        $auditLogger->bulkPdfDownloaded(
            actorUserId: $user->id,
            actorRoleId: $user->role_id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $requestId,
            totalCount: $result->totalCount,
            createdCount: $result->createdCount,
            reusedCount: $result->reusedCount,
        );

        Log::info('Bulk QR PDF downloaded.', [
            'total_count' => $result->totalCount,
            'created_count' => $result->createdCount,
            'reused_count' => $result->reusedCount,
        ]);

        $fileName = 'lembar-qr-nasabah-massal-'.now('Asia/Jakarta')->format('Ymd-His').'.pdf';
        $pdfBinary = $result->pdfBinary;

        return response()->streamDownload(
            static function () use ($pdfBinary): void {
                echo $pdfBinary;
            },
            $fileName,
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }
}
