<?php

namespace App\Filament\Company\Resources\CashSessions\Pages;

use App\Filament\Company\Resources\CashSessions\CashSessionResource;
use App\Models\CashSession;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListCashSessions extends ListRecords
{
    protected static string $resource = CashSessionResource::class;

    protected function authorizeAccess(): void
    {
        Gate::authorize('viewAny', CashSession::class);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Abrir caixa')];
    }
}
