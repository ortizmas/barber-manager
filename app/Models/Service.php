<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_category_id', 'name', 'description', 'price', 'duration_minutes', 'is_active'])]
class Service extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'duration_minutes' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }
}
