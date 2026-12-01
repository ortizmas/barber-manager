<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_id', 'name', 'description', 'price', 'visit_limit', 'is_active'])]
class ClubPlan extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'visit_limit' => 'integer', 'is_active' => 'boolean'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
