<?php

namespace App\Services\Kiosk;

use App\Enums\TerminationReason;
use App\Exceptions\KioskLoginRejectedException;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class KioskSessionService
{

    public function __construct(private readonly KioskActivityLogger $activityLogger) {}

    public function start(
        LobbyDevice $device,
        string $sessionId,
        ?string $ipAddress,
        ?string $userAgent,
        ?User $user = null,
    ): LobbyDeviceSession {
        return DB::transaction(function () use ($device, $sessionId, $ipAddress, $userAgent, $user): LobbyDeviceSession {
            $lockedDevice = LobbyDevice::withTrashed()
                ->whereKey($device->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedDevice instanceof LobbyDevice || $lockedDevice->trashed() || ! $lockedDevice->is_active) {
                throw KioskLoginRejectedException::deviceInactive();
            }

            $hasOpenSession = LobbyDeviceSession::query()
                ->where('lobby_device_id', $lockedDevice->id)
                ->whereNull('ended_at')
                ->exists();

            if ($hasOpenSession) {
                throw KioskLoginRejectedException::deviceLocked();
            }

            $request = request();
            $actor = $user ?? $request->user() ?? $lockedDevice->user;

            if (! $actor instanceof User) {
                throw KioskLoginRejectedException::deviceInactive();
            }

            $now = now();

            $session = LobbyDeviceSession::query()->create([
                'lobby_device_id'  => $lockedDevice->id,
                'session_id'       => $sessionId,
                'ip_address'       => $ipAddress,
                'user_agent'       => $userAgent !== null ? Str::limit($userAgent, 512, '') : null,
                'started_at'       => $now,
                'last_activity_at' => $now,
            ]);

            $lockedDevice->forceFill([
                'active_session_id' => $sessionId,
                'last_seen_at'      => $now,
                'last_ip_address'   => $ipAddress,
            ])->save();

            $this->activityLogger->sessionStarted($request, $actor, $lockedDevice);

            return $session;
        });
    }
    public function current(LobbyDevice $device, ?string $sessionId = null): ?LobbyDeviceSession
    {
        $currentDevice = LobbyDevice::withTrashed()->find($device->getKey());

        if (! $currentDevice instanceof LobbyDevice || $currentDevice->trashed() || ! $currentDevice->is_active) {
            return null;
        }

        $targetSessionId = $sessionId ?? $currentDevice->active_session_id;

        if ($targetSessionId === null || $currentDevice->active_session_id !== $targetSessionId) {
            return null;
        }

        return LobbyDeviceSession::query()
            ->where('lobby_device_id', $currentDevice->id)
            ->where('session_id', $targetSessionId)
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();
    }
    public function touch(
        LobbyDevice $device,
        string $sessionId,
        ?string $ipAddress = null,
    ): ?LobbyDeviceSession {
        $currentDeviceSession = $this->current($device, $sessionId);

        if (! $currentDeviceSession instanceof LobbyDeviceSession) {
            return null;
        }

        $now = now();
        $resolvedIp = $ipAddress ?? (app()->bound('request') ? request()->ip() : null);

        $deviceAttributes = [
            'last_seen_at' => $now,
        ];

        if ($resolvedIp !== null) {
            $deviceAttributes['last_ip_address'] = $resolvedIp;
        }

        $device->forceFill($deviceAttributes)->save();

        $currentDeviceSession->forceFill([
            'last_activity_at' => $now,
        ])->save();

        return $currentDeviceSession;
    }
    public function end(
        LobbyDevice $device,
        TerminationReason $reason,
        ?User $terminatedBy = null,
        ?string $sessionId = null,
    ): ?LobbyDeviceSession {
        return DB::transaction(function () use ($device, $reason, $terminatedBy, $sessionId): ?LobbyDeviceSession {
            $lockedDevice = LobbyDevice::withTrashed()
                ->whereKey($device->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedDevice instanceof LobbyDevice) {
                return null;
            }

            if ($sessionId !== null && $lockedDevice->active_session_id !== null && $lockedDevice->active_session_id !== $sessionId) {
                return null;
            }

            $openSessionQuery = LobbyDeviceSession::query()
                ->where('lobby_device_id', $lockedDevice->id)
                ->whereNull('ended_at');

            if ($sessionId !== null) {
                $openSessionQuery->where('session_id', $sessionId);
            }

            $openSession = $openSessionQuery
                ->latest('started_at')
                ->first();

            if ($openSession instanceof LobbyDeviceSession) {
                $openSession->forceFill([
                    'ended_at'           => now(),
                    'termination_reason' => $reason,
                    'terminated_by'      => $terminatedBy?->getKey(),
                ])->save();
            }

            if ($lockedDevice->active_session_id !== null) {
                $lockedDevice->forceFill([
                    'active_session_id' => null,
                ])->save();
            }

            return $openSession;
        });
    }

    public function rotateSessionId(LobbyDevice $device, string $newSessionId): void
    {
        DB::transaction(function () use ($device, $newSessionId): void {
            $lockedDevice = LobbyDevice::withTrashed()
                ->whereKey($device->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedDevice instanceof LobbyDevice || $lockedDevice->active_session_id === null) {
                return;
            }

            // Resolve via the device's existing active_session_id, NOT $newSessionId
            $openSession = $this->current($lockedDevice);

            if (! $openSession instanceof LobbyDeviceSession) {
                return;
            }

            $now = now();

            $openSession->forceFill([
                'session_id'       => $newSessionId,
                'last_activity_at' => $now,
            ])->save();

            $lockedDevice->forceFill([
                'active_session_id' => $newSessionId,
                'last_seen_at'      => $now,
            ])->save();
        });
    }
}
