<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'email', 'phone', 'is_active'])]
class Customer extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'whatsapp_consented_at' => 'immutable_datetime',
            'reminder_email_consented_at' => 'immutable_datetime',
        ];
    }
}
