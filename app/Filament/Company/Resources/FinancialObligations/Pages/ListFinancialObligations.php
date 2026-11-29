<?php

namespace App\Filament\Company\Resources\FinancialObligations\Pages;

use App\Filament\Company\Resources\FinancialObligations\FinancialObligationResource;
use App\Models\FinancialObligation;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListFinancialObligations extends ListRecords
{
    protected static string $resource = FinancialObligationResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', FinancialObligation::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
