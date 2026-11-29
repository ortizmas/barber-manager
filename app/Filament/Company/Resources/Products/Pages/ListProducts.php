<?php

namespace App\Filament\Company\Resources\Products\Pages;

use App\Filament\Company\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Product::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
