<?php

namespace App\Filament\Company\Pages;

use App\Filament\Company\Schemas\ReportPeriodFields;
use App\Services\Reports\FinancialReport;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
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
        return $schema->statePath('data')->columns(['default' => 1, 'sm' => 3])
            ->components(ReportPeriodFields::make());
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
