<?php

namespace App\Services\Kiosk\Printing;

use App\Models\LobbyDevice;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Exceptions\PrinterNotConfiguredException;

/**
 * Resolves the per device printer address with a validated configuration fallback.
 *
 * An invalid device override fails closed instead of silently printing to the
 * shared default, because slips carry customer data.
 */
final class PrinterAddressResolver
{
    public function resolve(?LobbyDevice $device): PrinterAddress
    {
        $deviceOverride = $this->normalize($device?->printer_ip);

        if ($deviceOverride !== null) {
            return new PrinterAddress(
                $this->validate($deviceOverride, PrinterNotConfiguredException::REASON_DEVICE_INVALID),
            );
        }

        $configured = config('bpr.kiosk.printer_ip');
        $configAddress = $this->normalize(is_string($configured) ? $configured : null);

        if ($configAddress === null) {
            throw new PrinterNotConfiguredException(PrinterNotConfiguredException::REASON_CONFIG_MISSING);
        }

        return new PrinterAddress(
            $this->validate($configAddress, PrinterNotConfiguredException::REASON_CONFIG_INVALID),
        );
    }

    private function normalize(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $normalized = trim($address);

        return $normalized === '' ? null : $normalized;
    }

    private function validate(string $address, string $reason): string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            throw new PrinterNotConfiguredException($reason);
        }

        return $address;
    }
}
