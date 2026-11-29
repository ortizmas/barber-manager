<?php

namespace App\Filament\Company\Resources\StockMovements\Pages;

use App\Actions\StockMovements\RecordStockMovement;
use App\Filament\Company\Resources\StockMovements\StockMovementResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateStockMovement extends CreateRecord
{
    protected static string $resource = StockMovementResource::class;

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
        return app(RecordStockMovement::class)->handle($data, $this->requestId);
    }
}
