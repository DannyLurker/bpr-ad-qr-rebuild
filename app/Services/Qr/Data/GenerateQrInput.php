<?php

namespace App\Services\Qr\Data;

final readonly class GenerateQrInput
{
    public function __construct(
        public string $cif,
        public int $actorUserId,
        public ?int $actorRoleId,
        public ?string $ipAddress,
        public ?string $userAgent,
        public string $requestId,
    ) {}
}
