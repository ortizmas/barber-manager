<?php

namespace App\Filament\Resources\TenantUsers\Pages;

use App\Enums\PlanLimit;
use App\Filament\Resources\TenantUsers\UserResource;
use App\Models\Tenant;
use App\Services\Subscriptions\PlanAccess;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Tenant::query()->findOrFail($data['tenant_id']);

        return app(PlanAccess::class)->createWithinLimit(
            $tenant, PlanLimit::Users, 'data.tenant_id', fn (): Model => parent::handleRecordCreation($data),
        );
    }
}
