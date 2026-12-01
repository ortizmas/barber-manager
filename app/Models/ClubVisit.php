<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['club_cycle_id', 'appointment_id', 'created_by'])]
class ClubVisit extends Model
{
    use BelongsToTenant;
}
