<?php

namespace App\Filament\Company\Pages;

use App\Models\Branch;
use App\Services\Reports\FinancialReport;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

class FinancialReports extends Page
{
    use WithPagination;

    protected static ?string $slug = 'relatorios-financeiros';

    protected static ?string $title = 'Relatórios financeiros';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected string $view = 'filament.company.pages.financial-reports';

    public array $data = [];

    #[Locked]
    public array $appliedFilters = [];

    public static function canAccess(): bool
    {
        return FinancialReport::canView();
    }

    public function mount(): void
    {
        $date = CarbonImmutable::now(app(TenantContext::class)->get()->timezone);
        $this->appliedFilters = ['from' => $date->startOfMonth()->toDateString(), 'until' => $date->endOfMonth()->toDateString()];
        $this->reportFilters->fill($this->appliedFilters);
    }

    public function reportFilters(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'sm' => 3])->components([
            DatePicker::make('from')->label('Data inicial')->format('Y-m-d')->required(),
            DatePicker::make('until')->label('Data final')->format('Y-m-d')->required(),
            Select::make('branch_id')->label('Unidade')->placeholder('Todas')->searchable()
                ->options(fn () => Branch::withTrashed()->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getSearchResultsUsing(fn (string $search) => Branch::withTrashed()
                    ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                ->getOptionLabelUsing(fn ($value) => filter_var($value, FILTER_VALIDATE_INT) !== false
                    ? Branch::withTrashed()->whereKey($value)->value('name') : null),
        ]);
    }

    public function applyFilters(): void
    {
        $this->appliedFilters = app(FinancialReport::class)->validateFilters($this->reportFilters->getState());
        $this->resetPage();
        unset($this->report);
    }

    #[Computed]
    public function report(): array
    {
        return app(FinancialReport::class)->handle($this->appliedFilters);
    }
}
