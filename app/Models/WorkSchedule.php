<?php

namespace App\Models;

use App\Enums\Weekday;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['professional_id', 'branch_id', 'weekday', 'starts_at', 'ends_at', 'is_active'])]
class WorkSchedule extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['weekday' => Weekday::class, 'is_active' => 'boolean', 'work_date' => 'immutable_date'];
    }

    /** @return BelongsTo<Professional, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
