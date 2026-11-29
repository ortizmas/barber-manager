<?php

namespace App\Filament\Company\Resources\WorkSchedules\Pages;

use App\Actions\WorkSchedules\SaveWorkSchedule;
use App\Filament\Company\Resources\WorkSchedules\WorkScheduleResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditWorkSchedule extends EditRecord
{
    protected static string $resource = WorkScheduleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveWorkSchedule::class)->handle($data, $record);
    }
}
