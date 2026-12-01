<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListPlans extends ListRecords
{
    protected static string $resource = PlanResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', Plan::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
