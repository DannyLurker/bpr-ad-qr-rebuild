<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ActivityLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int|null $actor_user_id
 * @property int|null $actor_role_id
 * @property int|null $lobby_device_id
 * @property string $action
 * @property string|null $target_type
 * @property string|null $target_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'actor_user_id',
    'actor_role_id',
    'lobby_device_id',
    'action',
    'target_type',
    'target_id',
    'ip_address',
    'user_agent',
    'metadata',
    'created_at',
])]
class ActivityLog extends Model
{
    /** @use HasFactory<ActivityLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Bootstrap the model and enforce append-only immutability.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('ActivityLog records are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('ActivityLog records are append-only and cannot be deleted.');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the user who performed this action, if not system-initiated.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Get the role of the actor at the time of the action.
     *
     * @return BelongsTo<Role, $this>
     */
    public function actorRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'actor_role_id');
    }

    /**
     * Get the lobby device associated with this activity log, if any.
     *
     * @return BelongsTo<LobbyDevice, $this>
     */
    public function lobbyDevice(): BelongsTo
    {
        return $this->belongsTo(LobbyDevice::class);
    }
}
