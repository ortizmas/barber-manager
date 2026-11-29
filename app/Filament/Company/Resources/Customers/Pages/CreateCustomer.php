<?php

namespace App\Filament\Company\Resources\Customers\Pages;

use App\Actions\Customers\SaveCustomer;
use App\Filament\Company\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveCustomer::class)->handle($data);
    }
}
