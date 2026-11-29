<?php

namespace App\Filament\Company\Resources\FinancialEntries\Pages;

use App\Filament\Company\Resources\FinancialEntries\FinancialEntryResource;
use App\Models\FinancialEntry;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListFinancialEntries extends ListRecords
{
    protected static string $resource = FinancialEntryResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', FinancialEntry::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
