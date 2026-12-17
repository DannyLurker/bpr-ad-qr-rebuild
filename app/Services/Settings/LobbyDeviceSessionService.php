<?php

namespace App\Services\Settings;

use App\Enums\TerminationReason;
use App\Exceptions\SessionAlreadyEndedException;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use App\Services\Settings\Data\LobbyDeviceSessionData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

final class LobbyDeviceSessionService
{
    public function __construct(
        private readonly KioskSessionService $kioskSessionService,
    ) {}

    /**
     * @return array{
     *     active_sessions: list<LobbyDeviceSessionData>,
     *     recent_sessions: list<LobbyDeviceSessionData>,
     *     pagination: array{current_page: int, per_page: int, total: int, last_page: int},
     * }
     */
    public function list(int $page): array
    {
        $activeSessions = [];

        $activeQuery = $this->withRelations(LobbyDeviceSession::query())
            ->whereNull('ended_at')
            ->orderByDesc('started_at')
            ->orderByDesc('id');

        foreach ($activeQuery->get() as $session) {
            $activeSessions[] = LobbyDeviceSessionData::fromModel($session);
        }

        $recentPaginator = $this->withRelations(LobbyDeviceSession::query())
            ->whereNotNull('ended_at')
            ->orderByDesc('ended_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'page', $page);

        $recentSessions = [];

        foreach ($recentPaginator->items() as $session) {
            $recentSessions[] = LobbyDeviceSessionData::fromModel($session);
        }

        return [
            'active_sessions' => $activeSessions,
            'recent_sessions' => $recentSessions,
            'pagination' => [
                'current_page' => (int) $recentPaginator->currentPage(),
                'per_page' => (int) $recentPaginator->perPage(),
                'total' => (int) $recentPaginator->total(),
                'last_page' => (int) $recentPaginator->lastPage(),
            ],
        ];
    }

    /**
     * @throws SessionAlreadyEndedException
     */
    public function terminate(Request $request, User $actor, LobbyDeviceSession $session): LobbyDeviceSessionData
    {
        return DB::transaction(function () use ($request, $actor, $session): LobbyDeviceSessionData {
            /** @var LobbyDeviceSession $lockedSession */
            $lockedSession = LobbyDeviceSession::query()
                ->whereKey($session->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->ended_at !== null) {
                throw new SessionAlreadyEndedException('Sesi kios sudah berakhir.');
            }

            /** @var LobbyDevice $device */
            $device = LobbyDevice::withTrashed()
                ->whereKey($lockedSession->lobby_device_id)
                ->lockForUpdate()
                ->firstOrFail();

            $closedSession = $this->kioskSessionService->end(
                $device,
                TerminationReason::RemoteAdmin,
                $actor,
                $lockedSession->session_id,
            );

            if ($closedSession === null) {
                throw new SessionAlreadyEndedException('Sesi kios sudah berakhir.');
            }

            ActivityLog::query()->create([
                'actor_user_id' => $actor->id,
                'actor_role_id' => $actor->role_id,
                'lobby_device_id' => $device->id,
                'action' => 'kiosk.session_terminated_remote',
                'target_type' => 'lobby_device_session',
                'target_id' => (string) $lockedSession->id,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
                'metadata' => [
                    'request_id' => AssignRequestId::resolve($request),
                    'device_code' => $device->device_code,
                    'session_record_id' => (int) $lockedSession->id,
                    'kiosk_ip' => $lockedSession->ip_address,
                    'reason' => TerminationReason::RemoteAdmin->value,
                    'description' => 'Mengakhiri sesi kios dari jarak jauh.',
                ],
            ]);

            Session::getHandler()->destroy($lockedSession->session_id);

            /** @var LobbyDeviceSession $freshSession */
            $freshSession = $this->withRelations(LobbyDeviceSession::query())
                ->whereKey($lockedSession->getKey())
                ->firstOrFail();

            return LobbyDeviceSessionData::fromModel($freshSession);
        });
    }

    /**
     * @param  Builder<LobbyDeviceSession>  $query
     * @return Builder<LobbyDeviceSession>
     */
    private function withRelations(Builder $query): Builder
    {
        return $query->with([
            'lobbyDevice' => fn ($relationQuery) => $relationQuery->withTrashed(),
            'user' => fn ($relationQuery) => $relationQuery->withTrashed(),
            'terminatedBy',
        ]);
    }
}
