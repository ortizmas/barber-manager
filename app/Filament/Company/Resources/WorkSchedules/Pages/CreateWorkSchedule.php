<?php

namespace App\Filament\Company\Resources\WorkSchedules\Pages;

use App\Actions\WorkSchedules\SaveWorkSchedule;
use App\Filament\Company\Resources\WorkSchedules\WorkScheduleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateWorkSchedule extends CreateRecord
{
    protected static string $resource = WorkScheduleResource::class;

    protected function getRedirectUrl(): string
    {
        return WorkScheduleResource::getUrl('index');
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveWorkSchedule::class)->createBatch($data);
    }
}
