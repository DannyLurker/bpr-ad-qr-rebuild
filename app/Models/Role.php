<?php

namespace App\Models;

use App\Enums\RoleCode;
use Carbon\CarbonImmutable;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property RoleCode|null $code
 * @property string $name
 * @property string|null $description
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['code', 'name', 'description'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /**
     * Treat corrupted stored role codes as an invalid role instead of throwing.
     *
     * @return Attribute<RoleCode|null, RoleCode|string|null>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value): ?RoleCode {
                if ($value instanceof RoleCode) {
                    return $value;
                }

                return is_string($value) ? RoleCode::tryFrom($value) : null;
            },
            set: static function (RoleCode|string|null $value): ?string {
                return $value instanceof RoleCode ? $value->value : $value;
            },
        );
    }

    /**
     * Get the users assigned to this role.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the activity logs recorded under this role.
     *
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'actor_role_id');
    }
}
