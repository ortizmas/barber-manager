<?php

namespace App\Filament\Resources\Branches\Pages;

use App\Actions\Branches\CreateBranch as CreateBranchAction;
use App\Filament\Resources\Branches\BranchResource;
use App\Models\Tenant;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBranch extends CreateRecord
{
    protected static string $resource = BranchResource::class;

    /**
     * The company is resolved from the selected value and passed explicitly to
     * the business action, so the branch ownership never comes from a raw form
     * payload.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Tenant::query()->findOrFail($data['tenant_id']);

        return app(CreateBranchAction::class)->handle($tenant, $data);
    }
}
