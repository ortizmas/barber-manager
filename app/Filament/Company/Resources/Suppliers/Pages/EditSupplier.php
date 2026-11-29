<?php

namespace App\Filament\Company\Resources\Suppliers\Pages;

use App\Actions\Suppliers\SaveSupplier;
use App\Filament\Company\Resources\Suppliers\SupplierResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditSupplier extends EditRecord
{
    protected static string $resource = SupplierResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveSupplier::class)->handle($data, $record);
    }
}
