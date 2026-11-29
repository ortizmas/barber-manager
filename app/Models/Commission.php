<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['professional_id', 'financial_entry_id', 'rate', 'base_amount', 'amount', 'currency', 'earned_at'])]
class Commission extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'earned_at' => 'immutable_datetime'];
    }

    public function payment(): HasOne
    {
        return $this->hasOne(FinancialEntry::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function financialEntry(): BelongsTo
    {
        return $this->belongsTo(FinancialEntry::class);
    }
}
