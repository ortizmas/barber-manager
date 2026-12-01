<?php

namespace App\Filament\Company\Resources\ClubCycles;

use App\Enums\FinancialCategoryType;
use App\Filament\Company\Resources\ClubCycles\Pages\CreateClubCycle;
use App\Filament\Company\Resources\ClubCycles\Pages\ListClubCycles;
use App\Models\Branch;
use App\Models\ClubCycle;
use App\Models\FinancialCategory;
use App\Models\PaymentMethod;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ClubCycleResource extends Resource
{
    protected static ?string $model = ClubCycle::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'assinantes-do-clube';

    protected static ?string $modelLabel = 'ciclo do clube';

    protected static ?string $pluralModelLabel = 'assinantes do clube';

    protected static string|UnitEnum|null $navigationGroup = 'Fidelidade';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pagamento do ciclo')->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                Select::make('customer_id')->label('Cliente')->required()->searchable()
                    ->relationship('customer', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->saveRelationshipsUsing(null),
                Select::make('club_plan_id')->label('Plano')->required()->searchable()
                    ->relationship('clubPlan', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true)->whereHas('service', fn (Builder $query) => $query->where('is_active', true)))
                    ->saveRelationshipsUsing(null),
                self::lookup('branch_id', 'Unidade', fn (): Builder => Branch::query()->where('is_active', true)),
                self::lookup('financial_category_id', 'Categoria de receita', fn (): Builder => FinancialCategory::query()
                    ->where('is_active', true)->where('type', FinancialCategoryType::Income->value)),
                self::lookup('payment_method_id', 'Método de pagamento', fn (): Builder => PaymentMethod::query()->where('is_active', true)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['financialEntry'])->withCount('visits'))
            ->columns([
                TextColumn::make('customer.name')->label('Cliente')->searchable(),
                TextColumn::make('plan_name')->label('Plano')->searchable(),
                TextColumn::make('service.name')->label('Serviço'),
                TextColumn::make('starts_on')->label('Início')->date('d/m/Y')->sortable(),
                TextColumn::make('expires_on')->label('Expira em')->date('d/m/Y')->sortable(),
                TextColumn::make('status')->label('Situação')->badge()->state(fn (ClubCycle $record): string => $record->expires_on->toDateString() > CarbonImmutable::now(app(TenantContext::class)->get()?->timezone)->toDateString() ? 'Vigente' : 'Encerrado'),
                TextColumn::make('remaining_visits')->label('Atendimentos restantes')
                    ->state(fn (ClubCycle $record): int => $record->visit_limit - $record->visits_count),
                TextColumn::make('financialEntry.amount')->label('Mensalidade paga')
                    ->money(fn (ClubCycle $record): string => $record->financialEntry->currency, locale: 'pt_BR'),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('starts_on')->orderByDesc('id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClubCycles::route('/'),
            'create' => CreateClubCycle::route('/criar'),
        ];
    }

    private static function lookup(string $field, string $label, Closure $options): Select
    {
        return Select::make($field)->label($label)->required()->searchable()
            ->options(fn (): array => $options()->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getSearchResultsUsing(fn (string $search): array => $options()->whereLike('name', '%'.$search.'%')
                ->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getOptionLabelUsing(fn ($value): ?string => filter_var($value, FILTER_VALIDATE_INT) !== false
                ? $options()->whereKey($value)->value('name') : null);
    }
}
