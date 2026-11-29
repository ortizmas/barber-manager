<?php

namespace App\Filament\Company\Resources\WorkSchedules\Pages;

use App\Filament\Company\Resources\WorkSchedules\WorkScheduleResource;
use App\Models\WorkSchedule;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListWorkSchedules extends ListRecords
{
    protected static string $resource = WorkScheduleResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', WorkSchedule::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
