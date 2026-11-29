<?php

namespace App\Filament\Company\Resources\Professionals\Pages;

use App\Filament\Company\Resources\Professionals\ProfessionalResource;
use App\Models\Professional;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListProfessionals extends ListRecords
{
    protected static string $resource = ProfessionalResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Professional::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
