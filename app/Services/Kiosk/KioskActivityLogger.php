<?php

declare(strict_types=1);

namespace App\Services\Kiosk;

use App\Enums\KioskEntryMode;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class KioskActivityLogger
{
    public function sessionStarted(Request $request, User $user, LobbyDevice $device): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.session_started',
            actor: $user,
            device: $device,
            reason: null,
            description: 'Memulai sesi perangkat kios lobi.',
        );
    }

    public function rejectedActive(Request $request, User $user, LobbyDevice $device): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.login_rejected_active',
            actor: $user,
            device: $device,
            reason: 'device_locked',
            description: 'Menolak login kios karena perangkat masih memiliki sesi aktif.',
        );
    }

    public function loginRejectedInactive(Request $request, User $user, ?LobbyDevice $device = null): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.login_rejected_inactive',
            actor: $user,
            device: $device,
            reason: 'device_inactive',
            description: 'Menolak login kios karena perangkat tidak terdaftar atau tidak aktif.',
        );
    }

    public function sessionRevoked(
        Request $request,
        User $user,
        ?LobbyDevice $device,
        string $reason = 'session_mismatch',
    ): ActivityLog {
        return $this->record(
            request: $request,
            action: 'kiosk.session_revoked',
            actor: $user,
            device: $device,
            reason: $reason,
            description: 'Mencabut sesi perangkat kios karena kunci sesi tidak cocok atau perangkat dinonaktifkan.',
        );
    }

    public function exitAuthorized(Request $request, User $admin, LobbyDevice $device): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.exit_authorized',
            actor: $admin,
            device: $device,
            reason: 'kiosk_exit_modal',
            description: 'Mengakhiri sesi kios melalui otorisasi admin.',
        );
    }

    public function exitRejected(
        Request $request,
        User $kioskUser,
        LobbyDevice $device,
        string $reason = 'invalid_credentials',
    ): ActivityLog {
        return $this->record(
            request: $request,
            action: 'kiosk.exit_rejected',
            actor: $kioskUser,
            device: $device,
            reason: $reason,
            description: 'Menolak percobaan keluar dari kios karena kredensial admin tidak valid.',
        );
    }

    public function entryAccepted(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        KioskEntryMode $entryMode,
    ): ActivityLog {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.entry_accepted',
            cif: $cif,
            description: 'Menerima entri nasabah di kios lobi.',
            metadata: ['entry_mode' => $entryMode->value],
        );
    }

    public function entryRejected(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        KioskEntryMode $entryMode,
        string $reason,
        ?string $cif = null,
    ): ActivityLog {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.entry_rejected',
            cif: $cif,
            description: 'Menolak entri nasabah di kios lobi.',
            metadata: [
                'entry_mode' => $entryMode->value,
                'reason' => $reason,
            ],
        );
    }

    public function pinFailed(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        int $remainingAttempts,
        ?string $reason = null,
    ): ActivityLog {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.pin_failed',
            cif: $cif,
            description: $reason === 'locked'
                ? 'Menolak percobaan PIN karena akses nasabah sedang terkunci sementara.'
                : 'PIN nasabah salah.',
            metadata: [
                'reason' => $reason,
                'remaining_attempts' => $remainingAttempts,
            ],
        );
    }

    public function pinLocked(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        int $lockMinutes,
        CarbonImmutable $lockedUntil,
    ): ActivityLog {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.pin_locked',
            cif: $cif,
            description: 'Mengunci akses PIN nasabah sementara karena percobaan gagal berulang.',
            metadata: [
                'lock_minutes' => $lockMinutes,
                'locked_until' => $lockedUntil->toIso8601String(),
            ],
        );
    }

    public function pinVerified(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        string $via,
    ): ActivityLog {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.pin_verified',
            cif: $cif,
            description: 'PIN nasabah berhasil diverifikasi.',
            metadata: ['via' => $via],
        );
    }

    public function pinChanged(Request $request, User $actor, ?LobbyDevice $device, string $cif): ActivityLog
    {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.pin_changed',
            cif: $cif,
            description: 'Nasabah mengganti PIN sementara menjadi PIN baru.',
        );
    }

    public function transactionSelected(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $cif,
        string $transactionType,
    ): ActivityLog {
        return $this->recordCustomerAction(
            request: $request,
            actor: $actor,
            device: $device,
            action: 'kiosk.transaction_selected',
            cif: $cif,
            description: 'Nasabah memilih jenis transaksi di kios lobi.',
            metadata: ['transaction_type' => $transactionType],
        );
    }

    /**
     * Record a kiosk action that targets a known customer CIF or an unresolved entry.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function recordCustomerAction(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $action,
        ?string $cif,
        string $description,
        array $metadata = [],
    ): ActivityLog {
        return $this->write(
            request: $request,
            action: $action,
            actor: $actor,
            device: $device,
            targetType: $cif !== null ? 'customer' : null,
            targetId: $cif !== null ? Str::limit($cif, 100, '') : null,
            description: $description,
            metadata: $metadata,
        );
    }

    private function record(
        Request $request,
        string $action,
        ?User $actor,
        ?LobbyDevice $device,
        ?string $reason,
        string $description,
    ): ActivityLog {
        return $this->write(
            request: $request,
            action: $action,
            actor: $actor,
            device: $device,
            targetType: 'lobby_device',
            targetId: $device !== null ? (string) $device->getKey() : null,
            description: $description,
            metadata: ['reason' => $reason],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function write(
        Request $request,
        string $action,
        ?User $actor,
        ?LobbyDevice $device,
        ?string $targetType,
        ?string $targetId,
        string $description,
        array $metadata,
    ): ActivityLog {
        $resolvedMetadata = array_filter([
            ...$metadata,
            'request_id' => AssignRequestId::resolve($request),
            'role' => $actor?->role?->code?->value,
            'device_code' => $device?->device_code,
            'description' => $description,
        ], static fn (mixed $value): bool => $value !== null);

        return ActivityLog::query()->create([
            'actor_user_id' => $actor?->getKey(),
            'actor_role_id' => $actor?->role_id,
            'lobby_device_id' => $device?->getKey(),
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) ($request->userAgent() ?? ''), 512, ''),
            'metadata' => $resolvedMetadata,
        ]);
    }
}
