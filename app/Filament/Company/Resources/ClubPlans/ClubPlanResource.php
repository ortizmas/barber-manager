<?php

namespace App\Filament\Company\Resources\ClubPlans;

use App\Filament\Company\Resources\ClubPlans\Pages\CreateClubPlan;
use App\Filament\Company\Resources\ClubPlans\Pages\EditClubPlan;
use App\Filament\Company\Resources\ClubPlans\Pages\ListClubPlans;
use App\Models\ClubPlan;
use App\Support\CatalogEntryDetails;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ClubPlanResource extends Resource
{
    protected static ?string $model = ClubPlan::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'planos-do-clube';

    protected static ?string $modelLabel = 'plano do clube';

    protected static ?string $pluralModelLabel = 'planos do clube';

    protected static string|UnitEnum|null $navigationGroup = 'Fidelidade';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plano mensal')->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('name')->label('Nome')->maxLength(CatalogEntryDetails::NAME_MAX_LENGTH)->required(),
                Select::make('service_id')->label('Serviço incluído')
                    ->relationship('service', 'name', modifyQueryUsing: fn (Builder $query, ?ClubPlan $record) => $query
                        ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $record?->service_id)))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                TextInput::make('price')->label('Mensalidade')->inputMode('decimal')
                    ->prefix(fn (): ?string => app(TenantContext::class)->get()?->currency)->required(),
                TextInput::make('visit_limit')->label('Atendimentos por ciclo')->integer()->minValue(1)->maxValue(2147483647)->required(),
                Toggle::make('is_active')->label('Ativo')->default(true),
                Textarea::make('description')->label('Descrição')->maxLength(CatalogEntryDetails::DESCRIPTION_MAX_LENGTH)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nome')->searchable()->sortable(),
            TextColumn::make('service.name')->label('Serviço'),
            TextColumn::make('price')->label('Mensalidade')
                ->money(fn (): ?string => app(TenantContext::class)->get()?->currency, locale: 'pt_BR'),
            TextColumn::make('visit_limit')->label('Atendimentos por ciclo'),
            IconColumn::make('is_active')->label('Ativo')->boolean(),
        ])->filters([
            TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
        ])->recordActions([EditAction::make()])->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClubPlans::route('/'),
            'create' => CreateClubPlan::route('/criar'),
            'edit' => EditClubPlan::route('/{record}/editar'),
        ];
    }
}
