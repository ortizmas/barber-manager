<?php

namespace App\Filament\Company\Resources\ClubPlans\Pages;

use App\Filament\Company\Resources\ClubPlans\ClubPlanResource;
use App\Models\ClubPlan;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListClubPlans extends ListRecords
{
    protected static string $resource = ClubPlanResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', ClubPlan::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
