<?php

namespace App\Filament\Company\Resources\ScheduleBlocks\Pages;

use App\Actions\ScheduleBlocks\SaveScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\ScheduleBlockResource;
use App\Models\ScheduleBlock;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditScheduleBlock extends EditRecord
{
    protected static string $resource = ScheduleBlockResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ScheduleBlock $record */
        $record = $this->getRecord();
        $timezone = ScheduleBlockResource::timezone();

        $data['starts_at'] = $record->starts_at->setTimezone($timezone)->format(SaveScheduleBlock::LOCAL_DATETIME_FORMAT);
        $data['ends_at'] = $record->ends_at->setTimezone($timezone)->format(SaveScheduleBlock::LOCAL_DATETIME_FORMAT);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveScheduleBlock::class)->handle($data, $record);
    }
}
