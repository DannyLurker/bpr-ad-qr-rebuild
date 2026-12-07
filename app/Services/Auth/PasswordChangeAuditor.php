<?php

namespace App\Services\Auth;

use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class PasswordChangeAuditor
{
    /**
     * Write an immutable audit row for a password change.
     */
    public function record(
        User $user,
        string $action,
        string $description,
        Request $request,
    ): void {
        ActivityLog::query()->create([
            'actor_user_id' => $user->id,
            'actor_role_id' => $user->role_id,
            'lobby_device_id' => $user->lobbyDevice?->id,
            'action' => $action,
            'target_type' => 'user',
            'target_id' => (string) $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) ($request->userAgent() ?? ''), 512, ''),
            'metadata' => [
                'request_id' => AssignRequestId::resolve($request),
                'description' => $description,
            ],
        ]);
    }
}
