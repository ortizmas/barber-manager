<?php

namespace App\Filament\Company\Resources\FinancialEntries\Pages;

use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Filament\Company\Resources\FinancialEntries\FinancialEntryResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateFinancialEntry extends CreateRecord
{
    protected static string $resource = FinancialEntryResource::class;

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
        return app(RecordFinancialEntry::class)->handle($data, $this->requestId);
    }
}
