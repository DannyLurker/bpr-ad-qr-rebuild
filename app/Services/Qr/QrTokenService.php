<?php

namespace App\Services\Qr;

use App\Models\ActivityLog;
use App\Models\TokenCif;
use App\Services\Qr\Data\GenerateQrInput;
use App\Services\Qr\Data\QrTokenResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class QrTokenService
{
    private const ACTION = 'qr_generation';

    private const TARGET_TYPE = 'token_cif';

    private const MAX_CODE_ATTEMPTS = 5;

    private const DISPLAY_TIMEZONE = 'Asia/Jakarta';

    public function __construct(
        private readonly QrTokenCodeGenerator $codeGenerator,
        private readonly QrPayloadBuilder $payloadBuilder,
        private readonly QrPngRenderer $pngRenderer,
    ) {}

    /**
     * Mint a token for the CIF or return the existing token for that CIF.
     */
    public function generate(GenerateQrInput $input): QrTokenResult
    {
        $existingToken = $this->findByCif($input->cif);

        if ($existingToken instanceof TokenCif) {
            return $this->buildResult($existingToken, false);
        }

        for ($attempt = 1; $attempt <= self::MAX_CODE_ATTEMPTS; $attempt++) {
            $code = $this->codeGenerator->generate();
            $payload = $this->payloadBuilder->build($code);
            $pngDataUrl = $this->pngRenderer->renderDataUrl($payload);

            try {
                $token = DB::transaction(function () use ($code, $input): TokenCif {
                    $token = TokenCif::query()->create([
                        'code' => $code,
                        'customer_cif' => $input->cif,
                        'created_by' => $input->actorUserId,
                    ]);

                    ActivityLog::create([
                        'actor_user_id' => $input->actorUserId,
                        'actor_role_id' => $input->actorRoleId,
                        'action' => self::ACTION,
                        'target_type' => self::TARGET_TYPE,
                        'target_id' => $token->id,
                        'ip_address' => $input->ipAddress,
                        'user_agent' => $input->userAgent,
                        'metadata' => ['code' => $token->code],
                    ]);

                    return $token;
                });
            } catch (UniqueConstraintViolationException) {
                $existingToken = $this->findByCif($input->cif);

                if ($existingToken instanceof TokenCif) {
                    return $this->buildResult($existingToken, false);
                }

                continue;
            }

            $token->refresh();

            return $this->buildResult($token, true, $pngDataUrl);
        }

        Log::error('QR token code generation exhausted its retry budget.', [
            'attempts' => self::MAX_CODE_ATTEMPTS,
        ]);

        throw new RuntimeException(
            'Unable to generate a unique QR token code after five attempts.'
        );
    }

    private function findByCif(string $cif): ?TokenCif
    {
        return TokenCif::query()->where('customer_cif', $cif)->first();
    }

    private function buildResult(
        TokenCif $token,
        bool $created,
        ?string $pngDataUrl = null,
    ): QrTokenResult {
        $payload = $this->payloadBuilder->build($token->code);

        return new QrTokenResult(
            created: $created,
            code: $token->code,
            cif: $token->customer_cif,
            qrPayload: $payload,
            qrPngDataUrl: $pngDataUrl ?? $this->pngRenderer->renderDataUrl($payload),
            createdAt: $token->created_at
                ->timezone(self::DISPLAY_TIMEZONE)
                ->format('Y-m-d\TH:i:sP'),
        );
    }
}
