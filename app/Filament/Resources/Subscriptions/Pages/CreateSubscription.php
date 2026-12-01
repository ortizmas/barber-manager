<?php

namespace App\Filament\Resources\Subscriptions\Pages;

use App\Actions\Subscriptions\CreateSubscription as RegisterSubscription;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateSubscription extends CreateRecord
{
    protected static string $resource = SubscriptionResource::class;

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
        return app(RegisterSubscription::class)->handle($data, $this->requestId);
    }
}
