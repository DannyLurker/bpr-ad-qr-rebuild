<?php

namespace App\Enums;

enum TerminationReason: string
{
    case RemoteAdmin = 'remote_admin';
    case KioskExitModal = 'kiosk_exit_modal';
    case Expired = 'expired';
    case System = 'system';

    /**
     * Get the Indonesian display label for the termination reason.
     */
    public function label(): string
    {
        return match ($this) {
            self::RemoteAdmin => 'Dihentikan Admin',
            self::KioskExitModal => 'Keluar dari Kios',
            self::Expired => 'Sesi Kedaluwarsa',
            self::System => 'Sistem',
        };
    }
}
