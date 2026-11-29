<?php

namespace App\Filament\Company\Resources\Customers\Pages;

use App\Actions\Customers\SaveCustomer;
use App\Filament\Company\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveCustomer::class)->handle($data, $record);
    }
}
