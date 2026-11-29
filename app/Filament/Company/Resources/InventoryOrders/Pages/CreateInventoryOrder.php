<?php

namespace App\Filament\Company\Resources\InventoryOrders\Pages;

use App\Actions\InventoryOrders\RecordInventoryOrder;
use App\Filament\Company\Resources\InventoryOrders\InventoryOrderResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateInventoryOrder extends CreateRecord
{
    protected static string $resource = InventoryOrderResource::class;

    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $requestId;

    public function mount(): void
    {
        $this->requestId = (string) Str::uuid();

        parent::mount();
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(RecordInventoryOrder::class)->handle($data, $this->requestId);
    }
}
