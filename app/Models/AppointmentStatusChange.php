<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['branch_id', 'actor_id', 'support_session_id', 'previous_status', 'new_status', 'occurred_at', 'reason'])]
class AppointmentStatusChange extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'previous_status' => AppointmentStatus::class,
            'new_status' => AppointmentStatus::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
