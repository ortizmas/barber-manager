<?php

namespace App\Filament\Company\Resources\ServiceCategories\Pages;

use App\Filament\Company\Resources\ServiceCategories\ServiceCategoryResource;
use App\Models\ServiceCategory;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListServiceCategories extends ListRecords
{
    protected static string $resource = ServiceCategoryResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', ServiceCategory::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
