<?php

namespace App\Filament\Company\Resources\Services\Pages;

use App\Actions\Services\SaveService;
use App\Filament\Company\Resources\Services\ServiceResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditService extends EditRecord
{
    protected static string $resource = ServiceResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveService::class)->handle($data, $record);
    }
}
