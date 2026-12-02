<?php

namespace App\Filament\Company\Pages;

use App\Enums\AppointmentReportGrouping;
use App\Filament\Company\Schemas\ReportPeriodFields;
use App\Services\Reports\AppointmentReport;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

class ManagementReports extends Page
{
    use WithPagination;

    protected static ?string $slug = 'relatorios-gerenciais';

    protected static ?string $title = 'Relatórios gerenciais';

    protected static string|UnitEnum|null $navigationGroup = 'Agendamentos';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected string $view = 'filament.company.pages.management-reports';

    public array $data = [];

    #[Locked]
    public array $appliedFilters = [];

    public static function canAccess(): bool
    {
        return AppointmentReport::canView();
    }

    public function mount(): void
    {
        $date = CarbonImmutable::now(app(TenantContext::class)->get()->timezone);
        $this->appliedFilters = [
            'from' => $date->startOfMonth()->toDateString(),
            'until' => $date->toDateString(),
            'grouping' => AppointmentReportGrouping::Professional->value,
        ];
        $this->reportFilters->fill($this->appliedFilters);
    }

    public function reportFilters(Schema $schema): Schema
    {
        abort_unless(static::canAccess(), 403);

        return $schema->statePath('data')->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->components([
            ...ReportPeriodFields::make(),
            Select::make('grouping')->label('Agrupar por')->options(AppointmentReportGrouping::class)->selectablePlaceholder(false)->required(),
        ]);
    }

    public function applyFilters(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->appliedFilters = app(AppointmentReport::class)->validateFilters($this->reportFilters->getState());
        $this->resetPage();
        unset($this->report);
    }

    #[Computed]
    public function report(): array
    {
        return app(AppointmentReport::class)->handle($this->appliedFilters);
    }
}
