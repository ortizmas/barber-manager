<?php

namespace App\Models;

use App\Enums\CouponType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'type', 'discount_value', 'currency', 'starts_on', 'ends_on', 'max_uses', 'is_active'])]
class Coupon extends Model
{
    use BelongsToTenant;

    public const CODE_LENGTH = 40;

    public const CODE_PATTERN = 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/';

    public static function normalizeCode(mixed $code): mixed
    {
        return is_string($code) ? strtoupper(trim($code)) : $code;
    }

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'discount_value' => 'decimal:2',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'max_uses' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
