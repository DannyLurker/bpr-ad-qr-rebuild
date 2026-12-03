<?php

namespace App\Enums;

enum RoleCode: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case LobbyDevice = 'lobby_device';

    /**
     * Get the Indonesian display label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::LobbyDevice => 'Perangkat Lobi',
        };
    }

    /**
     * Get the Indonesian description for the role.
     */
    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Pengelola penuh sistem dan konfigurasi',
            self::Admin => 'Staf operasional pengelola QR, saldo, dan reset PIN nasabah',
            self::LobbyDevice => 'Terminal kios lobi untuk cetak slip transaksi nasabah',
        };
    }
}
