<?php

namespace App\Models;

use App\Enums\InventoryOrderType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'supplier_id', 'customer_id', 'financial_entry_id', 'created_by', 'request_id', 'request_hash', 'type', 'occurred_on', 'currency', 'total'])]
class InventoryOrder extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['type' => InventoryOrderType::class, 'occurred_on' => 'immutable_date', 'total' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function financialEntry(): BelongsTo
    {
        return $this->belongsTo(FinancialEntry::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryOrderItem::class);
    }
}
