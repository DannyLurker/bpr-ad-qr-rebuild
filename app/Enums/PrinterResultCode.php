<?php

namespace App\Enums;

/**
 * Minimal outcome codes recorded for a thermal printer write.
 *
 * The kiosk never claims that paper physically printed; `WriteAccepted` means
 * the complete ESC/POS payload was accepted by the printer socket.
 */
enum PrinterResultCode: string
{
    case WriteAccepted = 'write_accepted';
    case ConnectionFailed = 'connection_failed';
    case WriteFailed = 'write_failed';
    case Timeout = 'timeout';

    /**
     * Determine whether the printer accepted the complete payload.
     */
    public function isAccepted(): bool
    {
        return $this === self::WriteAccepted;
    }
}
