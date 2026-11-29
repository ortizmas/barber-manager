<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'actor_id',
    'previous_branch_id',
    'branch_id',
    'previous_professional_id',
    'professional_id',
    'previous_starts_at',
    'previous_ends_at',
    'starts_at',
    'ends_at',
    'previous_status',
    'new_status',
    'occurred_at',
])]
class AppointmentReschedule extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'previous_starts_at' => 'immutable_datetime',
            'previous_ends_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'previous_status' => AppointmentStatus::class,
            'new_status' => AppointmentStatus::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
