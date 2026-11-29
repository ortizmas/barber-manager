<?php

namespace App\Models;

use App\Enums\FinancialCategoryType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'type', 'description', 'is_active'])]
class FinancialCategory extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['type' => FinancialCategoryType::class, 'is_active' => 'boolean'];
    }
}
