<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Actions\Tenants\OnboardTenant;
use App\Filament\Resources\Tenants\TenantResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    /**
     * Registering a company from the master panel runs the onboarding flow:
     * the company, its main branch and the owner user are created together and
     * the owner receives an invitation e-mail.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(OnboardTenant::class)->handle(
            Arr::except($data, ['owner_name', 'owner_email', 'branch_name']),
            [
                'name' => $data['owner_name'] ?? '',
                'email' => $data['owner_email'] ?? '',
            ],
            $data['branch_name'] ?? null,
        );
    }
}
