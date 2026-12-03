<?php

namespace App\Models;

use App\Enums\TerminationReason;
use Carbon\CarbonImmutable;
use Database\Factories\LobbyDeviceSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $lobby_device_id
 * @property int $user_id
 * @property string $session_id
 * @property string $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $last_activity_at
 * @property CarbonImmutable|null $ended_at
 * @property TerminationReason|null $termination_reason
 * @property int|null $terminated_by
 */
#[Fillable([
    'lobby_device_id',
    'user_id',
    'session_id',
    'ip_address',
    'user_agent',
    'started_at',
    'last_activity_at',
    'ended_at',
    'termination_reason',
    'terminated_by',
])]
class LobbyDeviceSession extends Model
{
    /** @use HasFactory<LobbyDeviceSessionFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * Bootstrap the model and ensure started_at defaults to the application timezone.
     */
    protected static function booted(): void
    {
        static::creating(function (self $session): void {
            $session->started_at ??= now();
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
            'started_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'ended_at' => 'datetime',
            'termination_reason' => TerminationReason::class,
        ];
    }

    /**
     * Get the lobby device associated with this session.
     *
     * @return BelongsTo<LobbyDevice, $this>
     */
    public function lobbyDevice(): BelongsTo
    {
        return $this->belongsTo(LobbyDevice::class);
    }

    /**
     * Get the user account associated with this session.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who terminated this session, if terminated remotely.
     *
     * @return BelongsTo<User, $this>
     */
    public function terminatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'terminated_by');
    }

    /**
     * Get the transaction logs printed during this session.
     *
     * @return HasMany<TransactionLog, $this>
     */
    public function transactionLogs(): HasMany
    {
        return $this->hasMany(TransactionLog::class, 'lobby_session_id');
    }
}
