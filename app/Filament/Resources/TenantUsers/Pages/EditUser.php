<?php

namespace App\Filament\Resources\TenantUsers\Pages;

use App\Filament\Resources\TenantUsers\UserResource;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;
}
