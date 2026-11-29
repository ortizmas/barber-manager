<?php

namespace App\Filament\Company\Resources\ScheduleBlocks\Pages;

use App\Filament\Company\Resources\ScheduleBlocks\ScheduleBlockResource;
use App\Models\ScheduleBlock;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListScheduleBlocks extends ListRecords
{
    protected static string $resource = ScheduleBlockResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', ScheduleBlock::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
