<?php

namespace App\Filament\Company\Resources\ClubPlans\Pages;

use App\Actions\Club\SaveClubPlan;
use App\Filament\Company\Resources\ClubPlans\ClubPlanResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditClubPlan extends EditRecord
{
    protected static string $resource = ClubPlanResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveClubPlan::class)->handle($data, $record);
    }
}
