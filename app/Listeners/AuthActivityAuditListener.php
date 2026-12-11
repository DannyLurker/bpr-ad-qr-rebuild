<?php

namespace App\Listeners;

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveUser;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

class AuthActivityAuditListener
{
    public const ACTION_LOGIN = 'auth.login';

    public const ACTION_LOGIN_FAILED = 'auth.login_failed';

    public const ACTION_LOGOUT = 'auth.logout';

    public const ACTION_SESSION_REVOKED_INACTIVE = 'auth.session_revoked_inactive';

    public const ACTION_PASSWORD_FORCED_CHANGE = 'auth.password_forced_change';

    public const ACTION_PASSWORD_CHANGED = 'auth.password_changed';

    public const FAILURE_REASON_ATTRIBUTE = 'auth.failure_reason';

    public const FAILURE_USER_ID_ATTRIBUTE = 'auth.failure_user_id';

    public const FAILURE_EMAIL_ATTRIBUTE = 'auth.failure_email';

    private const FAILURE_REASONS = [
        'invalid_credentials',
        'inactive_account',
        'deleted_account',
        'unknown_user',
        'device_locked',
        'device_inactive',
    ];

    /**
     * Record a successful login and the resolved client IP.
     */
    public function handleLogin(Login $event): void
    {
        if (! $this->isWebGuard($event->guard) || ! $event->user instanceof User) {
            return;
        }

        $request = $this->currentRequest();
        $user = $event->user;

        $user->forceFill([
            'last_login_ip' => $request?->ip(),
            'last_login_at' => now(),
        ])->saveQuietly();

        $this->record(
            user: $user,
            action: self::ACTION_LOGIN,
            description: 'Pengguna berhasil masuk ke sistem.',
            request: $request,
            metadata: [
                'role' => $user->role?->code?->value,
                'must_change_password' => $user->must_change_password,
            ],
        );
    }

    /**
     * Record a rejected login attempt without leaking the submitted password.
     */
    public function handleFailed(Failed $event): void
    {
        if (! $this->isWebGuard($event->guard)) {
            return;
        }

        $request = $this->currentRequest();
        $reason = $request?->attributes->get(self::FAILURE_REASON_ATTRIBUTE);
        $matchedUserId = $request?->attributes->get(self::FAILURE_USER_ID_ATTRIBUTE);
        $email = $request?->attributes->get(self::FAILURE_EMAIL_ATTRIBUTE);

        if (! is_string($email)) {
            $credentials = $event->credentials;
            $submitted = $credentials[Fortify::username()] ?? null;
            $email = is_string($submitted) ? $submitted : null;
        }

        ActivityLog::query()->create([
            'actor_user_id' => null,
            'actor_role_id' => null,
            'lobby_device_id' => null,
            'action' => self::ACTION_LOGIN_FAILED,
            'target_type' => 'user',
            'target_id' => $this->resolveTargetId($matchedUserId),
            'ip_address' => $request?->ip(),
            'user_agent' => $this->userAgent($request),
            'metadata' => [
                'email' => $email === null ? null : Str::limit(Str::lower(trim($email)), 255, ''),
                'reason' => $this->normalizeReason($reason),
                'request_id' => AssignRequestId::resolve($request),
                'description' => 'Percobaan masuk gagal.',
            ],
        ]);
    }

    /**
     * Record a voluntary logout or a revoked inactive session.
     */
    public function handleLogout(Logout $event): void
    {
        if (! $this->isWebGuard($event->guard) || ! $event->user instanceof User) {
            return;
        }

        $request = $this->currentRequest();
        $revoked = (bool) $request?->attributes->get(EnsureActiveUser::REVOKED_ATTRIBUTE);

        if ($revoked) {
            $this->record(
                user: $event->user,
                action: self::ACTION_SESSION_REVOKED_INACTIVE,
                description: 'Sesi pengguna dihentikan karena akun tidak aktif, terhapus, atau tanpa peran.',
                request: $request,
                metadata: [
                    'reason' => 'inactive_or_deleted',
                ],
            );

            return;
        }

        $this->record(
            user: $event->user,
            action: self::ACTION_LOGOUT,
            description: 'Pengguna keluar dari sistem.',
            request: $request,
            metadata: [
                'role' => $event->user->role?->code?->value,
            ],
        );
    }

    /**
     * Write one immutable audit row for the authenticated user.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function record(
        User $user,
        string $action,
        string $description,
        ?Request $request,
        array $metadata,
    ): void {
        ActivityLog::query()->create([
            'actor_user_id' => $user->id,
            'actor_role_id' => $user->role_id,
            'lobby_device_id' => $user->lobbyDevice?->id,
            'action' => $action,
            'target_type' => 'user',
            'target_id' => (string) $user->id,
            'ip_address' => $request?->ip(),
            'user_agent' => $this->userAgent($request),
            'metadata' => [
                ...$metadata,
                'request_id' => AssignRequestId::resolve($request),
                'description' => $description,
            ],
        ]);
    }

    private function isWebGuard(?string $guard): bool
    {
        return $guard === config('fortify.guard', 'web');
    }

    private function normalizeReason(mixed $reason): string
    {
        return is_string($reason) && in_array($reason, self::FAILURE_REASONS, true)
            ? $reason
            : 'invalid_credentials';
    }

    private function resolveTargetId(mixed $matchedUserId): ?string
    {
        if (is_int($matchedUserId) || is_string($matchedUserId)) {
            return (string) $matchedUserId;
        }

        return null;
    }

    private function userAgent(?Request $request): string
    {
        return Str::limit((string) ($request?->userAgent() ?? ''), 512, '');
    }

    private function currentRequest(): ?Request
    {
        return app()->bound('request') ? request() : null;
    }
}
