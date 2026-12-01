<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['club_plan_id', 'customer_id', 'service_id', 'financial_entry_id', 'request_id', 'plan_name', 'visit_limit', 'starts_on', 'expires_on'])]
class ClubCycle extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['visit_limit' => 'integer', 'starts_on' => 'immutable_date', 'expires_on' => 'immutable_date'];
    }

    public function clubPlan(): BelongsTo
    {
        return $this->belongsTo(ClubPlan::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function financialEntry(): BelongsTo
    {
        return $this->belongsTo(FinancialEntry::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(ClubVisit::class);
    }
}
