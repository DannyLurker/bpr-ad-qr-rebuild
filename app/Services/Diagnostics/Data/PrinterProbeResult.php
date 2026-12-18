<?php

namespace App\Services\Diagnostics\Data;

final readonly class PrinterProbeResult
{
    public function __construct(
        public string $state,
        public int $latencyMs,
    ) {}
}
