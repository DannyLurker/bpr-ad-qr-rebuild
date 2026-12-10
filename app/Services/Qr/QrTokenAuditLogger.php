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
            requestId: $input->requestId,
            action: 'qr_token.created',
            cif: $input->cif,
            description: 'Membuat kode QR nasabah.',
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
            requestId: $input->requestId,
            action: 'qr_token.pdf_downloaded',
            cif: $cif,
            description: 'Mengunduh lembar QR nasabah.',
        );
    }

    private function record(
        int $actorUserId,
        ?int $actorRoleId,
        ?string $ipAddress,
        ?string $userAgent,
        string $requestId,
        string $action,
        string $cif,
        string $description,
    ): void {
        ActivityLog::query()->create([
            'actor_user_id' => $actorUserId,
            'actor_role_id' => $actorRoleId,
            'lobby_device_id' => null,
            'action' => $action,
            'target_type' => 'customer',
            'target_id' => $cif,
            'ip_address' => $ipAddress,
            'user_agent' => Str::limit((string) $userAgent, 512, ''),
            'metadata' => [
                'request_id' => $requestId,
                'description' => $description,
            ],
        ]);
    }
}
