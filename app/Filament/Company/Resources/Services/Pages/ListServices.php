<?php

namespace App\Filament\Company\Resources\Services\Pages;

use App\Filament\Company\Resources\Services\ServiceResource;
use App\Models\Service;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListServices extends ListRecords
{
    protected static string $resource = ServiceResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Service::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
