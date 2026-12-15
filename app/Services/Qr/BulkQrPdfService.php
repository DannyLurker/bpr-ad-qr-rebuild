<?php

namespace App\Services\Qr;

use App\Models\TokenCif;
use App\Services\Qr\Data\BulkQrPdfResult;
use App\Services\Qr\Data\GenerateQrInput;
use Illuminate\Support\Collection;

/**
 * Mint missing bulk tokens and render the combined QR sheet in memory.
 *
 * Asset checks run before any database write. Missing CIFs are minted via
 * independent short QrTokenService transactions, never an outer transaction,
 * so concurrent writers stay safe under MySQL repeatable read isolation.
 */
final class BulkQrPdfService
{
    public function __construct(
        private readonly QrTokenService $qrTokenService,
        private readonly QrPayloadBuilder $payloadBuilder,
        private readonly QrPngRenderer $pngRenderer,
        private readonly QrSheetPdfRenderer $pdfRenderer,
    ) {}

    /**
     * @param  list<string>  $cifs
     */
    public function download(
        array $cifs,
        int $actorUserId,
        ?int $actorRoleId,
        ?string $ipAddress,
        ?string $userAgent,
        string $requestId,
    ): BulkQrPdfResult {
        $this->payloadBuilder->assertValidBaseUrl();
        $logoDataUri = $this->pdfRenderer->logoDataUri();

        /** @var Collection<string, TokenCif> $existingByCif */
        $existingByCif = TokenCif::query()
            ->whereIn('customer_cif', $cifs)
            ->get()
            ->keyBy('customer_cif');

        $createdCount = 0;
        /** @var list<array{cif: string, qrPngDataUrl: string}> $qrPngData */
        $qrPngData = [];

        foreach ($cifs as $cif) {
            $existing = $existingByCif->get($cif);

            if ($existing instanceof TokenCif) {
                $payload = $this->payloadBuilder->build($existing->code);
                $qrPngData[] = [
                    'cif' => $cif,
                    'qrPngDataUrl' => $this->pngRenderer->renderDataUrl($payload),
                ];

                continue;
            }

            $result = $this->qrTokenService->generate(new GenerateQrInput(
                cif: $cif,
                actorUserId: $actorUserId,
                actorRoleId: $actorRoleId,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            ));

            if ($result->created) {
                $createdCount++;
            }

            $qrPngData[] = [
                'cif' => $cif,
                'qrPngDataUrl' => $result->qrPngDataUrl,
            ];
        }

        $pdfBinary = $this->pdfRenderer->renderBulk($qrPngData, $logoDataUri);

        return new BulkQrPdfResult(
            pdfBinary: $pdfBinary,
            totalCount: count($cifs),
            createdCount: $createdCount,
            reusedCount: count($cifs) - $createdCount,
        );
    }
}
