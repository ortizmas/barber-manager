<?php

namespace App\Filament\Company\Resources\ScheduleBlocks\Pages;

use App\Actions\ScheduleBlocks\SaveScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\ScheduleBlockResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateScheduleBlock extends CreateRecord
{
    protected static string $resource = ScheduleBlockResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveScheduleBlock::class)->handle($data);
    }
}
