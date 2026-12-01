<?php

namespace App\Filament\Company\Resources\ClubCycles\Pages;

use App\Actions\Club\StartClubCycle;
use App\Filament\Company\Resources\ClubCycles\ClubCycleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateClubCycle extends CreateRecord
{
    protected static string $resource = ClubCycleResource::class;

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
        return app(StartClubCycle::class)->handle($data, $this->requestId);
    }
}
