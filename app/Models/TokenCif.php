<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\TokenCifFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $code
 * @property string $customer_cif
 * @property int|null $created_by
 * @property Carbon $created_at
 */
#[Fillable(['code', 'customer_cif', 'created_by'])]
class TokenCif extends Model
{
    /** @use HasFactory<TokenCifFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Resolve public QR routes by the token code instead of the internal ID.
     */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the user who minted this token.
     *
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
