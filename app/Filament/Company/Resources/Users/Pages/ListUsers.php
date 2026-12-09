<?php

namespace App\Filament\Company\Resources\Users\Pages;

use App\Filament\Company\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Convidar usuário')];
    }
}
