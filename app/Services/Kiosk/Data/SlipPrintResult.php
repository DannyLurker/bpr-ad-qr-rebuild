<?php

namespace App\Services\Kiosk\Data;

use App\Enums\ApiErrorCode;

/**
 * The HTTP ready result of one idempotent kiosk slip print request.
 *
 * @phpstan-type SlipPrintData array<string, mixed>
 */
final readonly class SlipPrintResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $details
     */
    private function __construct(
        public bool $accepted,
        public int $status,
        public ?ApiErrorCode $errorCode,
        public string $message,
        public array $data,
        public ?array $details,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function success(array $data, string $message = 'Slip telah dikirim ke printer.'): self
    {
        return new self(true, 200, null, $message, $data, null);
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function failure(
        ApiErrorCode $code,
        int $status,
        string $message,
        ?array $details = null,
    ): self {
        return new self(false, $status, $code, $message, [], $details);
    }
}
