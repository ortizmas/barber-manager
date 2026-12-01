<?php

namespace App\Filament\Resources\TenantUsers\Pages;

use App\Enums\PlanLimit;
use App\Filament\Resources\TenantUsers\UserResource;
use App\Models\Tenant;
use App\Services\Subscriptions\PlanAccess;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $current = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            $record->setRawAttributes($current->getAttributes(), sync: true);
            if (! isset($data['tenant_id']) || (int) $data['tenant_id'] === $record->tenant_id) {
                return parent::handleRecordUpdate($record, $data);
            }

            $tenant = Tenant::query()->findOrFail($data['tenant_id']);

            return app(PlanAccess::class)->createWithinLimit(
                $tenant, PlanLimit::Users, 'data.tenant_id', fn (): Model => parent::handleRecordUpdate($record, $data),
            );
        }, attempts: 3);
    }
}
