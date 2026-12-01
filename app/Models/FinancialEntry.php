<?php

namespace App\Models;

use App\Enums\FinancialCategoryType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['branch_id', 'financial_category_id', 'payment_method_id', 'created_by', 'commission_id', 'appointment_id', 'cash_session_id', 'request_id', 'type', 'description', 'amount', 'currency', 'occurred_on'])]
class FinancialEntry extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'type' => FinancialCategoryType::class,
            'amount' => 'decimal:2',
            'occurred_on' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
        ];
    }

    public function clubCycle(): HasOne
    {
        return $this->hasOne(ClubCycle::class);
    }

    public function couponRedemption(): HasOne
    {
        return $this->hasOne(CouponRedemption::class);
    }

    public function inventoryOrder(): HasOne
    {
        return $this->hasOne(InventoryOrder::class);
    }

    public function obligation(): HasOne
    {
        return $this->hasOne(FinancialObligation::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinancialCategory::class, 'financial_category_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
