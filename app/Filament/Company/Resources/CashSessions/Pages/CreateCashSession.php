<?php

namespace App\Filament\Company\Resources\CashSessions\Pages;

use App\Actions\CashSessions\OpenCashSession;
use App\Filament\Company\Resources\CashSessions\CashSessionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateCashSession extends CreateRecord
{
    protected static string $resource = CashSessionResource::class;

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
        return app(OpenCashSession::class)->handle($data, $this->requestId);
    }
}
