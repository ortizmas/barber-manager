<?php

namespace App\Filament\Company\Resources\FinancialCategories\Pages;

use App\Actions\FinancialCategories\SaveFinancialCategory;
use App\Filament\Company\Resources\FinancialCategories\FinancialCategoryResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditFinancialCategory extends EditRecord
{
    protected static string $resource = FinancialCategoryResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(SaveFinancialCategory::class)->handle($data, $record);
    }
}
