<?php

namespace App\Filament\Company\Resources\ClubPlans\Pages;

use App\Actions\Club\SaveClubPlan;
use App\Filament\Company\Resources\ClubPlans\ClubPlanResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateClubPlan extends CreateRecord
{
    protected static string $resource = ClubPlanResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveClubPlan::class)->handle($data);
    }
}
