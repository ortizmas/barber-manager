<?php

namespace App\Filament\Company\Resources\FinancialObligations\Pages;

use App\Actions\FinancialObligations\RecordFinancialObligation;
use App\Filament\Company\Resources\FinancialObligations\FinancialObligationResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateFinancialObligation extends CreateRecord
{
    protected static string $resource = FinancialObligationResource::class;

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
        return app(RecordFinancialObligation::class)->handle($data, $this->requestId);
    }
}
