<?php

namespace App\Filament\Company\Resources\Users\Pages;

use App\Actions\Users\SaveCompanyUser;
use App\Filament\Company\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['roles'] = $this->record->roles()->pluck('name')->all();
        $data['branch_ids'] = $this->record->branches()->pluck('branches.id')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // The e-mail field is disabled once the invitation is accepted, so it
        // is not part of the submitted data.
        $data['email'] ??= $record->getAttribute('email');

        return app(SaveCompanyUser::class)->handle($data, $record);
    }
}
