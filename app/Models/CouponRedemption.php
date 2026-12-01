<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['coupon_id', 'financial_entry_id', 'code', 'gross_amount', 'discount_amount', 'net_amount'])]
class CouponRedemption extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['gross_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'net_amount' => 'decimal:2'];
    }
}
