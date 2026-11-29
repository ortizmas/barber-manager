<?php

namespace App\Filament\Company\Resources\Products\Pages;

use App\Actions\Products\SaveProduct;
use App\Filament\Company\Resources\Products\ProductResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveProduct::class)->handle($data, $record);
    }
}
