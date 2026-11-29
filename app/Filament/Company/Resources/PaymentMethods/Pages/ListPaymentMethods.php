<?php

namespace App\Filament\Company\Resources\PaymentMethods\Pages;

use App\Filament\Company\Resources\PaymentMethods\PaymentMethodResource;
use App\Models\PaymentMethod;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListPaymentMethods extends ListRecords
{
    protected static string $resource = PaymentMethodResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', PaymentMethod::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
