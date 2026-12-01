<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Actions\Plans\SavePlan;
use App\Filament\Resources\Plans\PlanResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPlan extends EditRecord
{
    protected static string $resource = PlanResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SavePlan::class)->handle($data, $record);
    }
}
