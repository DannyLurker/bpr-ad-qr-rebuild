<?php

namespace App\Enums;

enum ApiErrorCode: string
{
    case BadRequest = 'BAD_REQUEST';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case Conflict = 'CONFLICT';
    case KioskSessionExpired = 'KIOSK_SESSION_EXPIRED';
    case PayloadTooLarge = 'PAYLOAD_TOO_LARGE';
    case CsrfMismatch = 'CSRF_MISMATCH';
    case ValidationError = 'VALIDATION_ERROR';
    case Locked = 'LOCKED';
    case RateLimited = 'RATE_LIMITED';
    case InternalError = 'INTERNAL_ERROR';
    case BadGateway = 'BAD_GATEWAY';
    case ServiceUnavailable = 'SERVICE_UNAVAILABLE';
    case GatewayTimeout = 'GATEWAY_TIMEOUT';
    case MaxLobbyDevicesReached = 'MAX_LOBBY_DEVICES_REACHED';
    case SessionAlreadyEnded = 'SESSION_ALREADY_ENDED';

    public function defaultStatus(): int
    {
        return match ($this) {
            self::BadRequest => 400,
            self::Unauthenticated => 401,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::Conflict => 409,
            self::KioskSessionExpired => 409,
            self::PayloadTooLarge => 413,
            self::CsrfMismatch => 419,
            self::ValidationError => 422,
            self::Locked => 423,
            self::RateLimited => 429,
            self::InternalError => 500,
            self::BadGateway => 502,
            self::ServiceUnavailable => 503,
            self::GatewayTimeout => 504,
            self::MaxLobbyDevicesReached => 422,
            self::SessionAlreadyEnded => 409,
        };
    }

    public function defaultMessage(): string
    {
        return match ($this) {
            self::BadRequest => 'Permintaan tidak valid.',
            self::Unauthenticated => 'Sesi Anda telah berakhir atau Anda belum masuk. Silakan masuk kembali.',
            self::Forbidden => 'Anda tidak memiliki izin untuk melakukan tindakan ini.',
            self::NotFound => 'Data atau layanan yang diminta tidak ditemukan.',
            self::MethodNotAllowed => 'Metode permintaan tidak diizinkan.',
            self::Conflict => 'Permintaan tidak dapat diproses karena konflik status data.',
            self::KioskSessionExpired => 'Sesi kios telah berakhir. Silakan mulai kembali.',
            self::PayloadTooLarge => 'Ukuran data atau berkas melebihi batas yang diizinkan.',
            self::CsrfMismatch => 'Sesi keamanan halaman telah kedaluwarsa. Silakan muat ulang dan coba lagi.',
            self::ValidationError => 'Data yang dikirim tidak valid.',
            self::Locked => 'Akses sementara terkunci. Silakan coba lagi beberapa saat lagi.',
            self::RateLimited => 'Terlalu banyak permintaan. Silakan tunggu beberapa saat sebelum mencoba lagi.',
            self::InternalError => 'Terjadi kesalahan pada sistem. Silakan hubungi administrator.',
            self::BadGateway => 'Layanan eksternal sedang mengalami gangguan. Silakan coba lagi.',
            self::ServiceUnavailable => 'Layanan sedang tidak tersedia sementara waktu. Silakan coba lagi.',
            self::GatewayTimeout => 'Waktu tunggu layanan eksternal habis. Silakan coba lagi.',
            self::MaxLobbyDevicesReached => 'Jumlah perangkat kios telah mencapai batas maksimum.',
            self::SessionAlreadyEnded => 'Sesi kios sudah berakhir.',
        };
    }
}
