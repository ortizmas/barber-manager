<?php

namespace App\Filament\Company\Resources\StockMovements\Pages;

use App\Filament\Company\Resources\StockMovements\StockMovementResource;
use App\Models\StockMovement;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', StockMovement::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
