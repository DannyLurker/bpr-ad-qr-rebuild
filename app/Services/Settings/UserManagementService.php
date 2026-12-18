<?php

namespace App\Services\Settings;

use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\Role;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use App\Services\Settings\Data\UserSummaryData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

final class UserManagementService
{
    public function __construct(
        private readonly KioskSessionService $kioskSessionService,
    ) {}

    /**
     * @param  array{page?: int|string, search?: string, role?: string, is_active?: bool|string|int}  $filters
     * @return array{users: LengthAwarePaginator<int, User>, super_admin_count: int}
     */
    public function list(array $filters): array
    {
        $query = User::query()
            ->with([
                'role',
                'creator:id,name',
                'lobbyDevice' => fn ($query) => $query->withTrashed(),
            ]);

        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = '%'.Str::lower($filters['search']).'%';
            $query->where(function ($query) use ($search): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
            });
        }

        if (isset($filters['role'])) {
            $query->whereHas('role', fn ($query) => $query->where('code', $filters['role']));
        }

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $users = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'page', (int) ($filters['page'] ?? 1));

        $activeSessionUserIds = [];

        if (config('session.driver') === 'database' && $users->isNotEmpty()) {
            $activeSessionUserIds = DB::table((string) config('session.table', 'sessions'))
                ->whereIn('user_id', $users->getCollection()->modelKeys())
                ->distinct()
                ->pluck('user_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
        }

        $users->getCollection()->each(function (User $user) use ($activeSessionUserIds): void {
            $user->setAttribute(
                'has_active_session',
                $user->role?->code === RoleCode::LobbyDevice
                    ? $user->lobbyDevice?->active_session_id !== null
                    : in_array((int) $user->getKey(), $activeSessionUserIds, true),
            );
        });

        return [
            'users' => $users,
            'super_admin_count' => User::query()
                ->whereHas('role', fn ($query) => $query->where('code', RoleCode::SuperAdmin->value))
                ->count(),
        ];
    }

    /**
     * @param  array{name: string, email: string, password: string, is_active?: bool|string|int, role?: string}  $values
     */
    public function create(Request $request, User $actor, array $values): UserSummaryData
    {
        return DB::transaction(function () use ($request, $actor, $values): UserSummaryData {
            Role::query()
                ->where('code', RoleCode::SuperAdmin->value)
                ->lockForUpdate()
                ->firstOrFail();

            $adminRole = Role::query()->where('code', RoleCode::Admin->value)->firstOrFail();
            $user = User::query()->create([
                'role_id' => $adminRole->id,
                'name' => $values['name'],
                'email' => Str::lower(trim($values['email'])),
                'password' => $values['password'],
                'is_active' => (bool) ($values['is_active'] ?? true),
                'must_change_password' => true,
                'created_by' => $actor->id,
            ]);

            $this->writeActivity($request, $actor, $user, 'user.created');

            return $this->toSummary($user);
        });
    }

    /**
     * @param  array{name: string, email: string, is_active: bool|string|int}  $values
     */
    public function update(Request $request, User $actor, User $target, array $values): UserSummaryData
    {
        return DB::transaction(function () use ($request, $actor, $target, $values): UserSummaryData {
            $user = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureAdminTarget($user);

            $wasActive = (bool) $user->is_active;
            $isActive = filter_var($values['is_active'], FILTER_VALIDATE_BOOLEAN);

            $user->forceFill([
                'name' => $values['name'],
                'email' => Str::lower(trim($values['email'])),
                'is_active' => $isActive,
            ]);

            if ($wasActive && ! $isActive) {
                $user->remember_token = null;
                $this->deleteDatabaseSessions((int) $user->getKey());
            }

            $user->save();

            $action = $wasActive === $isActive
                ? 'user.updated'
                : ($isActive ? 'user.reactivated' : 'user.deactivated');

            $this->writeActivity($request, $actor, $user, $action);

            return $this->toSummary($user);
        });
    }

    public function delete(Request $request, User $actor, User $target): void
    {
        DB::transaction(function () use ($request, $actor, $target): void {
            $user = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureAdminTarget($user);

            $user->forceFill([
                'is_active' => false,
                'remember_token' => null,
            ])->save();
            $this->deleteDatabaseSessions((int) $user->getKey());
            $user->delete();

            $this->writeActivity($request, $actor, $user, 'user.deleted');
        });
    }

    public function resetPassword(Request $request, User $actor, User $target, string $password): UserSummaryData
    {
        /** @var array{summary: UserSummaryData, session_id: string|null} $result */
        $result = DB::transaction(function () use ($request, $actor, $target, $password): array {
            $user = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            $roleCode = $user->role?->code;

            abort_if($roleCode === RoleCode::SuperAdmin, 403);
            abort_unless(in_array($roleCode, [RoleCode::Admin, RoleCode::LobbyDevice], true), 409);

            $user->forceFill([
                'password' => $password,
                'must_change_password' => true,
                'remember_token' => null,
            ])->save();
            $this->deleteDatabaseSessions((int) $user->getKey());

            $sessionIdToDestroy = null;

            if ($roleCode === RoleCode::LobbyDevice) {
                $device = LobbyDevice::withTrashed()
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($device instanceof LobbyDevice) {
                    $openSession = LobbyDeviceSession::query()
                        ->where('lobby_device_id', $device->getKey())
                        ->whereNull('ended_at')
                        ->latest('started_at')
                        ->lockForUpdate()
                        ->first();
                    $sessionId = $openSession->session_id ?? $device->active_session_id;

                    if ($sessionId !== null) {
                        $this->kioskSessionService->end(
                            $device,
                            TerminationReason::RemoteAdmin,
                            $actor,
                        );
                        $sessionIdToDestroy = $sessionId;
                    }
                }
            }

            $this->writeActivity($request, $actor, $user, 'user.password_reset_forced');

            return [
                'summary' => $this->toSummary($user),
                'session_id' => $sessionIdToDestroy,
            ];
        });

        if ($result['session_id'] !== null) {
            Session::getHandler()->destroy($result['session_id']);
        }

        return $result['summary'];
    }

    private function ensureAdminTarget(User $user): void
    {
        abort_if($user->role?->code === RoleCode::SuperAdmin, 403);
        abort_unless(
            $user->role?->code === RoleCode::Admin,
            409,
            'Kelola akun perangkat lobi melalui menu Perangkat Kios.',
        );
    }

    private function toSummary(User $user): UserSummaryData
    {
        $user->load(['role', 'creator:id,name', 'lobbyDevice']);

        $hasActiveSession = $user->role?->code === RoleCode::LobbyDevice
            ? $user->lobbyDevice?->active_session_id !== null
            : config('session.driver') === 'database'
            && DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->exists();

        $user->setAttribute('has_active_session', $hasActiveSession);

        return UserSummaryData::fromModel($user);
    }

    private function deleteDatabaseSessions(int $userId): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $userId)
                ->delete();
        }
    }

    private function writeActivity(Request $request, User $actor, User $target, string $action): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'action' => $action,
            'target_type' => 'user',
            'target_id' => (string) $target->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'metadata' => ['request_id' => AssignRequestId::resolve($request)],
        ]);
    }
}
