<?php

namespace App\Filament\Company\Resources\Professionals\Pages;

use App\Actions\Professionals\SaveProfessional;
use App\Filament\Company\Resources\Professionals\ProfessionalResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProfessional extends CreateRecord
{
    protected static string $resource = ProfessionalResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveProfessional::class)->handle($data);
    }
}
