<?php

namespace App\Filament\Company\Resources\ServiceCategories\Pages;

use App\Actions\ServiceCategories\SaveServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\ServiceCategoryResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditServiceCategory extends EditRecord
{
    protected static string $resource = ServiceCategoryResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveServiceCategory::class)->handle($data, $record);
    }
}
