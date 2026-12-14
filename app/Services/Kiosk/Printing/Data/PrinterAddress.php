<?php

namespace App\Services\Kiosk\Printing\Data;

/**
 * The validated printer address for one lobby device.
 *
 * The port and connect timeout are fixed by the LAN printer design and are
 * never supplied by a browser.
 */
final readonly class PrinterAddress
{
    public const PORT = 9100;

    public const CONNECT_TIMEOUT_SECONDS = 5;

    public function __construct(
        public string $ip,
    ) {}

    /**
     * Return the address in the bracketed form fsockopen expects for IPv6.
     */
    public function socketHost(): string
    {
        return str_contains($this->ip, ':') ? '['.$this->ip.']' : $this->ip;
    }
}
