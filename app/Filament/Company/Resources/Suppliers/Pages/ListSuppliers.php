<?php

namespace App\Filament\Company\Resources\Suppliers\Pages;

use App\Filament\Company\Resources\Suppliers\SupplierResource;
use App\Models\Supplier;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListSuppliers extends ListRecords
{
    protected static string $resource = SupplierResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Supplier::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
