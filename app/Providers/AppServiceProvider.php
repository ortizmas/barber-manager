<?php

namespace App\Providers;

use App\Http\Middleware\EnsureTenantContext;
use App\Support\Tenancy\TenantContext;
use Filament\Forms\Components\Select;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Select::configureUsing(fn (Select $field) => $field
            ->preload(fn (Select $component): bool => $component->isSearchable()
                && ($component->hasRelationship() || $component->hasDynamicSearchResults()))
            ->searchPrompt('Buscar opções'));

        SelectFilter::configureUsing(fn (SelectFilter $filter) => $filter->preload());

        Table::configureUsing(fn (Table $table) => $table
            ->searchPlaceholder('Pesquisar nesta lista')
            ->emptyStateIcon(Heroicon::OutlinedRectangleStack)
            ->emptyStateDescription(fn (HasTable $livewire): ?string => $livewire->getTable()->getFilterIndicators() === []
                ? null
                : 'Ajuste a busca ou remova os filtros para ver mais resultados.'));

        FilamentView::registerRenderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.support.banner'));

        Livewire::setUpdateRoute(fn ($handle, $path) => Route::post($path, $handle)
            ->middleware(['web', EnsureTenantContext::class]));
    }
}
