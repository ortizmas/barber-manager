<?php

namespace App\Filament\Company\Resources\Users\Pages;

use App\Actions\Users\SaveCompanyUser;
use App\Filament\Company\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveCompanyUser::class)->handle($data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Usuário criado e convite enviado';
    }
}
