<?php

namespace App\Filament\Company\Resources\Suppliers\Pages;

use App\Actions\Suppliers\SaveSupplier;
use App\Filament\Company\Resources\Suppliers\SupplierResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateSupplier extends CreateRecord
{
    protected static string $resource = SupplierResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveSupplier::class)->handle($data);
    }
}
