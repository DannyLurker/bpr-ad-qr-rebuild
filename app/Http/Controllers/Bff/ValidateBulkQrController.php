<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AssignRequestId;
use App\Http\Requests\Bff\ValidateBulkQrRequest;
use App\Models\User;
use App\Services\Qr\BulkQrLineParser;
use App\Services\Qr\QrTokenAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ValidateBulkQrController extends Controller
{
    public function __invoke(
        ValidateBulkQrRequest $request,
        BulkQrLineParser $parser,
        QrTokenAuditLogger $auditLogger,
    ): JsonResponse {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['Berkas daftar CIF wajib dipilih.'],
            ]);
        }

        $content = $this->uploadedFileContent($file);
        $result = $parser->parse($content);

        /** @var User $user */
        $user = $request->user();

        $auditLogger->bulkValidated(
            actorUserId: $user->id,
            actorRoleId: $user->role_id,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: AssignRequestId::resolve($request),
            totalLines: $result->totalLines,
            validCount: $result->validCount,
            invalidCount: $result->invalidCount,
            duplicateCount: $result->duplicateCount,
        );

        return $this->apiSuccess([
            'file_name' => $this->sanitizeFileName($file->getClientOriginalName()),
            'total_lines' => $result->totalLines,
            'valid_count' => $result->validCount,
            'invalid_count' => $result->invalidCount,
            'duplicate_count' => $result->duplicateCount,
            'valid_cifs' => $result->validCifs,
            'results' => $result->results,
        ], 'Daftar CIF berhasil divalidasi.');
    }

    private function uploadedFileContent(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return '';
        }

        $content = file_get_contents($path);

        return $content === false ? '' : $content;
    }

    private function sanitizeFileName(string $fileName): string
    {
        $normalized = str_replace('\\', '/', $fileName);
        $withoutControls = preg_replace('/\p{Cc}+/u', '', $normalized) ?? $normalized;

        return mb_substr(basename($withoutControls), 0, 120, 'UTF-8');
    }
}
