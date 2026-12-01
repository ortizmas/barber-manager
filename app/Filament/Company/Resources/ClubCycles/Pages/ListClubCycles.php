<?php

namespace App\Filament\Company\Resources\ClubCycles\Pages;

use App\Filament\Company\Resources\ClubCycles\ClubCycleResource;
use App\Models\ClubCycle;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListClubCycles extends ListRecords
{
    protected static string $resource = ClubCycleResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', ClubCycle::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
