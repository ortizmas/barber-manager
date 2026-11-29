<?php

namespace App\Filament\Company\Resources\InventoryOrders\Pages;

use App\Filament\Company\Resources\InventoryOrders\InventoryOrderResource;
use App\Models\InventoryOrder;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListInventoryOrders extends ListRecords
{
    protected static string $resource = InventoryOrderResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', InventoryOrder::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
