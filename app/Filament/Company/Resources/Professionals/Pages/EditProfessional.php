<?php

namespace App\Filament\Company\Resources\Professionals\Pages;

use App\Actions\Professionals\SaveProfessional;
use App\Filament\Company\Resources\Professionals\ProfessionalResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProfessional extends EditRecord
{
    protected static string $resource = ProfessionalResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveProfessional::class)->handle($data, $record);
    }
}
