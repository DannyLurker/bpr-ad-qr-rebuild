<?php

namespace App\Services\Qr;

use App\Models\ActivityLog;
use App\Services\Qr\Data\GenerateQrInput;
use Illuminate\Support\Str;

final class QrTokenAuditLogger
{
    /**
     * Record a token mint without exposing its public code or internal identifier.
     */
    public function created(GenerateQrInput $input): void
    {
        $this->record(
            actorUserId: $input->actorUserId,
            actorRoleId: $input->actorRoleId,
            ipAddress: $input->ipAddress,
            userAgent: $input->userAgent,
            action: 'qr_token.created',
            targetType: 'customer',
            targetId: $input->cif,
            metadata: [
                'request_id' => $input->requestId,
                'description' => 'Membuat kode QR nasabah.',
            ],
        );
    }

    /**
     * Record an issued PDF after it has rendered successfully.
     */
    public function pdfDownloaded(GenerateQrInput $input, string $cif): void
    {
        $this->record(
            actorUserId: $input->actorUserId,
            actorRoleId: $input->actorRoleId,
            ipAddress: $input->ipAddress,
            userAgent: $input->userAgent,
            action: 'qr_token.pdf_downloaded',
            targetType: 'customer',
            targetId: $cif,
            metadata: [
                'request_id' => $input->requestId,
                'description' => 'Mengunduh lembar QR nasabah.',
            ],
        );
    }

    /**
     * Record a bulk CIF list validation without file names or raw CIF lists.
     */
    public function bulkValidated(
        int $actorUserId,
        ?int $actorRoleId,
        ?string $ipAddress,
        ?string $userAgent,
        string $requestId,
        int $totalLines,
        int $validCount,
        int $invalidCount,
        int $duplicateCount,
    ): void {
        $this->record(
            actorUserId: $actorUserId,
            actorRoleId: $actorRoleId,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            action: 'qr_token.bulk_validated',
            targetType: 'qr_batch',
            targetId: null,
            metadata: [
                'request_id' => $requestId,
                'total_lines' => $totalLines,
                'valid_count' => $validCount,
                'invalid_count' => $invalidCount,
                'duplicate_count' => $duplicateCount,
                'description' => 'Memvalidasi daftar CIF massal.',
            ],
        );
    }

    /**
     * Record a bulk PDF download without token codes, payloads, or CIF lists.
     */
    public function bulkPdfDownloaded(
        int $actorUserId,
        ?int $actorRoleId,
        ?string $ipAddress,
        ?string $userAgent,
        string $requestId,
        int $totalCount,
        int $createdCount,
        int $reusedCount,
    ): void {
        $this->record(
            actorUserId: $actorUserId,
            actorRoleId: $actorRoleId,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            action: 'qr_token.bulk_pdf_downloaded',
            targetType: 'qr_batch',
            targetId: null,
            metadata: [
                'request_id' => $requestId,
                'total_count' => $totalCount,
                'created_count' => $createdCount,
                'reused_count' => $reusedCount,
                'description' => 'Mengunduh lembar QR nasabah massal.',
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(
        int $actorUserId,
        ?int $actorRoleId,
        ?string $ipAddress,
        ?string $userAgent,
        string $action,
        string $targetType,
        ?string $targetId,
        array $metadata,
    ): void {
        ActivityLog::query()->create([
            'actor_user_id' => $actorUserId,
            'actor_role_id' => $actorRoleId,
            'lobby_device_id' => null,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'ip_address' => $ipAddress,
            'user_agent' => Str::limit((string) $userAgent, 512, ''),
            'metadata' => $metadata,
        ]);
    }
}
