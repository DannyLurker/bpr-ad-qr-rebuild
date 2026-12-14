<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LobbyDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $user_id
 * @property string $device_code
 * @property string $device_name
 * @property string|null $location
 * @property bool $is_active
 * @property string|null $active_session_id
 * @property string|null $last_ip_address
 * @property string|null $printer_ip
 * @property CarbonImmutable|null $last_seen_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable([
    'user_id',
    'device_code',
    'device_name',
    'location',
    'is_active',
    'active_session_id',
    'last_ip_address',
    'printer_ip',
    'last_seen_at',
    'created_by',
])]
class LobbyDevice extends Model
{
    /** @use HasFactory<LobbyDeviceFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Get the user account bound to this lobby device.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who registered this lobby device.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the login sessions recorded for this lobby device.
     *
     * @return HasMany<LobbyDeviceSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(LobbyDeviceSession::class);
    }

    /**
     * Get the transaction print logs originating from this lobby device.
     *
     * @return HasMany<TransactionLog, $this>
     */
    public function transactionLogs(): HasMany
    {
        return $this->hasMany(TransactionLog::class);
    }

    /**
     * Get the activity logs associated with this lobby device.
     *
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
