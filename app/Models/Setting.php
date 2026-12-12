<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $max_lobby_devices
 * @property int $kiosk_idle_timeout_seconds
 * @property int $pin_max_failed_attempts
 * @property int $pin_lockout_minutes
 * @property int|null $updated_by
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'max_lobby_devices',
    'kiosk_idle_timeout_seconds',
    'pin_max_failed_attempts',
    'pin_lockout_minutes',
    'updated_by',
])]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    public const CREATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * Default attributes for the singleton settings record.
     *
     * @var array<string, int>
     */
    private const DEFAULT_ATTRIBUTES = [
        'id' => 1,
        'max_lobby_devices' => 1,
        'kiosk_idle_timeout_seconds' => 120,
        'pin_max_failed_attempts' => 5,
        'pin_lockout_minutes' => 15,
    ];

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = self::DEFAULT_ATTRIBUTES;

    /**
     * Retrieve the singleton settings row, creating baseline defaults if absent.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            collect(self::DEFAULT_ATTRIBUTES)->except('id')->all(),
        );
    }

    /**
     * Bootstrap the model and enforce the singleton row invariant.
     */
    protected static function booted(): void
    {
        static::creating(function (self $setting): void {
            if ($setting->id !== 1) {
                throw new LogicException('The settings table only permits a single row with id = 1.');
            }
        });

        static::updating(function (self $setting): void {
            if ($setting->id !== 1) {
                throw new LogicException('The settings table only permits a single row with id = 1.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('The singleton settings row cannot be deleted.');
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
            'id' => 'integer',
            'max_lobby_devices' => 'integer',
            'kiosk_idle_timeout_seconds' => 'integer',
            'pin_max_failed_attempts' => 'integer',
            'pin_lockout_minutes' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get the user who last updated the settings.
     *
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
