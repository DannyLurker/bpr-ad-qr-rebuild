<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CustomerPinFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $cif
 * @property string|null $pin_hash
 * @property string|null $temp_pin_hash
 * @property bool $must_change_pin
 * @property int $failed_attempts
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $pin_changed_at
 * @property int|null $last_reset_by
 * @property CarbonImmutable|null $last_reset_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'cif',
    'pin_hash',
    'temp_pin_hash',
    'must_change_pin',
    'failed_attempts',
    'locked_until',
    'pin_changed_at',
    'last_reset_by',
    'last_reset_at',
])]
#[Hidden(['pin_hash', 'temp_pin_hash'])]
class CustomerPin extends Model
{
    /** @use HasFactory<CustomerPinFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'must_change_pin' => true,
        'failed_attempts' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cif' => 'string',
            'pin_hash' => 'string',
            'temp_pin_hash' => 'string',
            'must_change_pin' => 'boolean',
            'failed_attempts' => 'integer',
            'locked_until' => 'datetime',
            'pin_changed_at' => 'datetime',
            'last_reset_at' => 'datetime',
        ];
    }

    /**
     * Get the staff user who last reset this customer's PIN.
     *
     * @return BelongsTo<User, $this>
     */
    public function lastResetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_reset_by');
    }
}
