<?php

namespace App\Filament\Company\Resources\InventoryOrders\Pages;

use App\Filament\Company\Resources\InventoryOrders\InventoryOrderResource;
use Filament\Resources\Pages\ViewRecord;

class ViewInventoryOrder extends ViewRecord
{
    protected static string $resource = InventoryOrderResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->getRecord()->load('items.product');
    }
}
