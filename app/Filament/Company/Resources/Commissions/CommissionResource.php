<?php

namespace App\Filament\Company\Resources\Commissions;

use App\Filament\Company\Resources\Commissions\Pages\ListCommissions;
use App\Models\Commission;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class CommissionResource extends Resource
{
    protected static ?string $model = Commission::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'comissoes';

    protected static ?string $modelLabel = 'comissão';

    protected static ?string $pluralModelLabel = 'comissões';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('professional.name')->label('Profissional')->searchable(),
                TextColumn::make('financialEntry.appointment_id')->label('Atendimento'),
                TextColumn::make('earned_at')->label('Gerada em')
                    ->dateTime('d/m/Y H:i', fn () => app(TenantContext::class)->get()?->timezone)->sortable(),
                TextColumn::make('base_amount')->label('Valor recebido')->money(fn (Commission $record) => $record->currency, locale: 'pt_BR'),
                TextColumn::make('rate')->label('Percentual')->numeric(decimalPlaces: 2, locale: 'pt_BR')->suffix('%'),
                TextColumn::make('amount')->label('Comissão')->money(fn (Commission $record) => $record->currency, locale: 'pt_BR')->sortable(),
            ])
            ->filters([SelectFilter::make('professional_id')->label('Profissional')->relationship('professional', 'name')->searchable()])
            ->defaultSort('earned_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListCommissions::route('/')];
    }
}
