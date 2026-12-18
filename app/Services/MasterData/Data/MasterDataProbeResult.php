<?php

namespace App\Services\MasterData\Data;

final readonly class MasterDataProbeResult
{
    public function __construct(
        public string $mode,
        public string $state,
        public ?int $httpStatus,
        public ?int $latencyMs,
    ) {}
}
