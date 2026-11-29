<?php

namespace App\Models;

use App\Enums\FinancialCategoryType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['branch_id', 'financial_category_id', 'created_by', 'request_id', 'type', 'description', 'amount', 'currency', 'due_on'])]
class FinancialObligation extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'type' => FinancialCategoryType::class,
            'amount' => 'decimal:2',
            'due_on' => 'immutable_date',
            'canceled_at' => 'immutable_datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->financial_entry_id === null && $this->canceled_at === null;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinancialCategory::class, 'financial_category_id');
    }

    public function financialEntry(): BelongsTo
    {
        return $this->belongsTo(FinancialEntry::class);
    }
}
