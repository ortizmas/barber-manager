<?php

namespace App\Filament\Company\Resources\FinancialCategories\Pages;

use App\Actions\FinancialCategories\SaveFinancialCategory;
use App\Filament\Company\Resources\FinancialCategories\FinancialCategoryResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateFinancialCategory extends CreateRecord
{
    protected static string $resource = FinancialCategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(SaveFinancialCategory::class)->handle($data);
    }
}
