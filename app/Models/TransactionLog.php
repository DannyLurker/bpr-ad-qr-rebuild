<?php

namespace App\Models;

use App\Enums\TransactionType;
use Carbon\CarbonImmutable;
use Database\Factories\TransactionLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property string $idempotency_key
 * @property int $lobby_device_id
 * @property int|null $lobby_session_id
 * @property string|null $account_owner_name
 * @property string|null $initiator_phone_number
 * @property string $cif
 * @property TransactionType $transaction_type
 * @property CarbonImmutable $transaction_date
 * @property string $account_number
 * @property string $account_type
 * @property string|null $source_of_funds
 * @property string $amount
 * @property string|null $remarks
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'idempotency_key',
    'lobby_device_id',
    'lobby_session_id',
    'account_owner_name',
    'initiator_phone_number',
    'cif',
    'transaction_type',
    'transaction_date',
    'account_number',
    'account_type',
    'source_of_funds',
    'amount',
    'remarks',
    'created_at',
])]
class TransactionLog extends Model
{
    /** @use HasFactory<TransactionLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Bootstrap the model and enforce append-only immutability.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('TransactionLog records are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('TransactionLog records are append-only and cannot be deleted.');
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
            'cif' => 'string',
            'account_number' => 'string',
            'transaction_type' => TransactionType::class,
            'transaction_date' => 'date',
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the lobby device where this slip was printed.
     *
     * @return BelongsTo<LobbyDevice, $this>
     */
    public function lobbyDevice(): BelongsTo
    {
        return $this->belongsTo(LobbyDevice::class);
    }

    /**
     * Get the lobby session active during this slip print, if available.
     *
     * @return BelongsTo<LobbyDeviceSession, $this>
     */
    public function lobbySession(): BelongsTo
    {
        return $this->belongsTo(LobbyDeviceSession::class, 'lobby_session_id');
    }
}
