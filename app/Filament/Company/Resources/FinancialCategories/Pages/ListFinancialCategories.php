<?php

namespace App\Filament\Company\Resources\FinancialCategories\Pages;

use App\Filament\Company\Resources\FinancialCategories\FinancialCategoryResource;
use App\Models\FinancialCategory;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListFinancialCategories extends ListRecords
{
    protected static string $resource = FinancialCategoryResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', FinancialCategory::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
