<?php

namespace App\Services\Logs;

use App\Enums\TransactionType;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\TransactionLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;

final class LogViewerService
{
    /**
     * Metadata keys containing any of these fragments (case insensitive) are
     * stripped before an activity row leaves the backend (spec 0016, AC-4).
     *
     * @var list<string>
     */
    private const SECRET_KEY_FRAGMENTS = ['pin', 'password', 'secret', 'token', 'credential'];

    /**
     * List activity logs with batched withTrashed() relations (spec 0016, AC-2).
     *
     * @param  array{page?: int|string|null, from?: string|null, until?: string|null, actor?: int|string|null, action_group?: string|null, cif?: string|null, lobby_device_id?: int|string|null, lobby_device_email?: string|null, ip_address?: string|null, sort?: string|null}  $filters
     * @return LengthAwarePaginator<int, ActivityLog>
     */
    public function activityLogs(array $filters): LengthAwarePaginator
    {
        $query = ActivityLog::query()
            ->with([
                'actor' => fn ($query) => $query->withTrashed(),
                'actorRole',
                'lobbyDevice' => fn ($query) => $query->withTrashed(),
                'lobbyDevice.user' => fn ($query) => $query->withTrashed(),
            ]);

        $from = $filters['from'] ?? null;
        if (is_string($from) && $from !== '') {
            $query->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay());
        }

        $until = $filters['until'] ?? null;
        if (is_string($until) && $until !== '') {
            $query->where('created_at', '<=', CarbonImmutable::parse($until)->endOfDay());
        }

        $actor = $filters['actor'] ?? null;
        if ($actor === 'system') {
            $query->whereNull('actor_user_id');
        } elseif (is_int($actor) || (is_string($actor) && ctype_digit($actor))) {
            $query->where('actor_user_id', (int) $actor);
        }

        $actionGroup = $filters['action_group'] ?? null;
        if (is_string($actionGroup) && $actionGroup !== '') {
            $prefix = $actionGroup.'.';
            $query->whereRaw('substr(action, 1, ?) = ?', [strlen($prefix), $prefix]);
        }

        $cif = $filters['cif'] ?? null;
        if (is_string($cif) && trim($cif) !== '') {
            $query->where('target_id', trim($cif));
        }

        $lobbyDeviceId = $filters['lobby_device_id'] ?? null;
        if (is_int($lobbyDeviceId) || (is_string($lobbyDeviceId) && ctype_digit($lobbyDeviceId))) {
            $query->where('lobby_device_id', (int) $lobbyDeviceId);
        }

        $lobbyDeviceEmail = $filters['lobby_device_email'] ?? null;
        if (is_string($lobbyDeviceEmail) && trim($lobbyDeviceEmail) !== '') {
            $query->whereIn('lobby_device_id', $this->deviceIdsForEmail(trim($lobbyDeviceEmail)));
        }

        $ipAddress = $filters['ip_address'] ?? null;
        if (is_string($ipAddress) && $ipAddress !== '') {
            $query->where('ip_address', $ipAddress);
        }

        $sort = (($filters['sort'] ?? null) === 'asc') ? 'asc' : 'desc';
        $page = max(1, (int) ($filters['page'] ?? 1));

        return $query
            ->orderBy('created_at', $sort)
            ->orderBy('id', $sort)
            ->paginate(15, ['*'], 'page', $page);
    }

    /**
     * List transaction logs with batched withTrashed() relations (spec 0016, AC-3).
     *
     * @param  array{page?: int|string|null, from?: string|null, until?: string|null, type?: string|null, search?: string|null, cif?: string|null, lobby_device_id?: int|string|null, lobby_device_email?: string|null, ip_address?: string|null, sort?: string|null}  $filters
     * @return LengthAwarePaginator<int, TransactionLog>
     */
    public function transactionLogs(array $filters): LengthAwarePaginator
    {
        $query = TransactionLog::query()
            ->with([
                'lobbyDevice' => fn ($query) => $query->withTrashed(),
                'lobbyDevice.user' => fn ($query) => $query->withTrashed(),
                'lobbySession',
            ]);

        $from = $filters['from'] ?? null;
        if (is_string($from) && $from !== '') {
            $query->where('transaction_date', '>=', CarbonImmutable::parse($from)->startOfDay()->toDateTimeString());
        }

        $until = $filters['until'] ?? null;
        if (is_string($until) && $until !== '') {
            $query->where('transaction_date', '<=', CarbonImmutable::parse($until)->endOfDay()->toDateTimeString());
        }

        $type = $filters['type'] ?? null;
        if (is_string($type) && trim($type) !== '') {
            $transactionType = TransactionType::tryFrom(trim($type));
            if ($transactionType !== null) {
                $query->where('transaction_type', $transactionType);
            }
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            // instr() keeps % and _ literal (no LIKE wildcards) on MySQL and SQLite.
            $term = Str::lower(trim($search));
            $query->where(function ($query) use ($term): void {
                $query->whereRaw('instr(lower(account_number), ?) > 0', [$term])
                    ->orWhereRaw('instr(lower(cif), ?) > 0', [$term])
                    ->orWhereRaw('instr(lower(account_owner_name), ?) > 0', [$term])
                    ->orWhereRaw('instr(lower(initiator_phone_number), ?) > 0', [$term]);
            });
        }

        $cif = $filters['cif'] ?? null;
        if (is_string($cif) && trim($cif) !== '') {
            $query->where('cif', trim($cif));
        }

        $lobbyDeviceId = $filters['lobby_device_id'] ?? null;
        if (is_int($lobbyDeviceId) || (is_string($lobbyDeviceId) && ctype_digit($lobbyDeviceId))) {
            $query->where('lobby_device_id', (int) $lobbyDeviceId);
        }

        $lobbyDeviceEmail = $filters['lobby_device_email'] ?? null;
        if (is_string($lobbyDeviceEmail) && trim($lobbyDeviceEmail) !== '') {
            $query->whereIn('lobby_device_id', $this->deviceIdsForEmail(trim($lobbyDeviceEmail)));
        }

        $ipAddress = $filters['ip_address'] ?? null;
        if (is_string($ipAddress) && $ipAddress !== '') {
            $query->whereHas('lobbySession', fn ($query) => $query->where('ip_address', $ipAddress));
        }

        $sort = (($filters['sort'] ?? null) === 'asc') ? 'asc' : 'desc';
        $page = max(1, (int) ($filters['page'] ?? 1));

        return $query
            ->orderBy('created_at', $sort)
            ->orderBy('id', $sort)
            ->paginate(15, ['*'], 'page', $page);
    }

    /**
     * Dropdown options for the Aktivitas tab (spec 0016, AC-2).
     *
     * @return array{actors: list<array{id: int, name: string, role_code: string|null, role_label: string|null, is_deleted: bool}>, devices: list<array{id: int, device_code: string, device_name: string, email: string|null, is_deleted: bool}>}
     */
    public function activityFilterOptions(): array
    {
        $actors = array_values(User::query()
            ->withTrashed()
            ->with('role')
            ->orderBy('name')
            ->get()
            ->map(static fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'role_code' => $user->role?->code?->value,
                'role_label' => $user->role?->code?->label(),
                'is_deleted' => $user->trashed(),
            ])
            ->all());

        return [
            'actors' => $actors,
            'devices' => $this->deviceFilterOptions(),
        ];
    }

    /**
     * Lobby device dropdown options, including soft deleted devices (spec 0016, AC-2).
     *
     * @return list<array{id: int, device_code: string, device_name: string, email: string|null, is_deleted: bool}>
     */
    public function deviceFilterOptions(): array
    {
        return array_values(LobbyDevice::query()
            ->withTrashed()
            ->with(['user' => fn ($query) => $query->withTrashed()])
            ->orderBy('device_code')
            ->get()
            ->map(static fn (LobbyDevice $device): array => [
                'id' => (int) $device->getKey(),
                'device_code' => $device->device_code,
                'device_name' => $device->device_name,
                'email' => $device->user?->email,
                'is_deleted' => $device->trashed(),
            ])
            ->all());
    }

    /**
     * Write the page open audit row (spec 0016, AC-5).
     *
     * Callers must let a failure here bubble up, so a view is never served unaudited.
     */
    public function recordPageViewed(Request $request, User $actor): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'action' => 'log_viewer.page_viewed',
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'metadata' => [
                'request_id' => AssignRequestId::resolve($request),
                'description' => 'Super Admin membuka halaman log.',
            ],
        ]);
    }

    /**
     * Recursively strip secret shaped keys from stored metadata (spec 0016, AC-4).
     *
     * @return array<int|string, mixed>
     */
    public function sanitizeMetadata(mixed $metadata): array
    {
        if (! is_array($metadata)) {
            return [];
        }

        $clean = [];

        foreach ($metadata as $key => $value) {
            if (is_string($key) && $this->isSecretKey($key)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitizeMetadata($value) : $value;
        }

        return $clean;
    }

    /**
     * @return SupportCollection<int, int>
     */
    private function deviceIdsForEmail(string $email): SupportCollection
    {
        return LobbyDevice::query()
            ->withTrashed()
            ->whereHas('user', fn ($query) => $query->withTrashed()->where('email', $email))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id);
    }

    private function isSecretKey(string $key): bool
    {
        $lowerKey = strtolower($key);

        foreach (self::SECRET_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lowerKey, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
