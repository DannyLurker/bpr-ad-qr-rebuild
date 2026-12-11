<?php

namespace App\Http\Middleware;

use App\Enums\RoleCode;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        if ($user instanceof User) {
            $user->loadMissing('role');
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $this->serializeAuthUser($user),
            ],
            'kiosk' => $user instanceof User && $user->role?->code === RoleCode::LobbyDevice ? [
                'heartbeat_seconds' => (int) config('bpr.kiosk.heartbeat_seconds'),
                'exit_clicks' => (int) config('bpr.kiosk.exit_clicks'),
                'exit_click_window_ms' => (int) config('bpr.kiosk.exit_click_window_ms'),
            ] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Serialize the authenticated user into a sanitized Inertia payload.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     is_active: bool,
     *     must_change_password: bool,
     *     role: array{id: int, code: string, name: string}|null
     * }|null
     */
    private function serializeAuthUser(mixed $user): ?array
    {
        if (! $user instanceof User) {
            return null;
        }

        $role = $user->role;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'must_change_password' => (bool) $user->must_change_password,
            'role' => $role !== null ? [
                'id' => $role->id,
                'code' => $role->code->value,
                'name' => $role->name,
            ] : null,
        ];
    }
}
