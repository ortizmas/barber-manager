<?php

namespace App\Filament\Company\Resources\ServiceCategories\Pages;

use App\Actions\ServiceCategories\SaveServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\ServiceCategoryResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateServiceCategory extends CreateRecord
{
    protected static string $resource = ServiceCategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveServiceCategory::class)->handle($data);
    }
}
