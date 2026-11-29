<?php

namespace App\Filament\Company\Resources\Products\Pages;

use App\Actions\Products\SaveProduct;
use App\Filament\Company\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveProduct::class)->handle($data);
    }
}
