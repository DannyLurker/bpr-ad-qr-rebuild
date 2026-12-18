<?php

namespace App\Services\Diagnostics;

use App\Services\Diagnostics\Contracts\PrinterProbeInterface;
use App\Services\Diagnostics\Data\PrinterProbeResult;
use App\Services\Kiosk\Printing\Data\PrinterAddress;

final class TcpPrinterProbe implements PrinterProbeInterface
{
    private const CONNECT_TIMEOUT_SECONDS = 2;

    public function __construct(
        private readonly int $port = PrinterAddress::PORT,
        private readonly int $connectTimeoutSeconds = self::CONNECT_TIMEOUT_SECONDS,
    ) {}

    public function probe(PrinterAddress $address): PrinterProbeResult
    {
        $startedAt = hrtime(true);
        $socket = @stream_socket_client(
            sprintf('tcp://%s:%d', $address->socketHost(), $this->port),
            $errorCode,
            $errorMessage,
            $this->connectTimeoutSeconds,
            STREAM_CLIENT_CONNECT,
        );

        if (is_resource($socket)) {
            fclose($socket);

            return new PrinterProbeResult('reachable', $this->elapsedMilliseconds($startedAt));
        }

        return new PrinterProbeResult('unreachable', $this->elapsedMilliseconds($startedAt));
    }

    private function elapsedMilliseconds(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
