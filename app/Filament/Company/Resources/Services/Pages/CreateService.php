<?php

namespace App\Filament\Company\Resources\Services\Pages;

use App\Actions\Services\SaveService;
use App\Filament\Company\Resources\Services\ServiceResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateService extends CreateRecord
{
    protected static string $resource = ServiceResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveService::class)->handle($data);
    }
}
