<?php

namespace App\Filament\Company\Resources\Customers\Pages;

use App\Filament\Company\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Customer::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
