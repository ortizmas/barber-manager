<?php

namespace App\Filament\Company\Resources\FinancialEntries;

use App\Actions\FinancialEntries\VoidFinancialEntry;
use App\Enums\FinancialCategoryType;
use App\Filament\Company\Resources\FinancialEntries\Pages\CreateFinancialEntry;
use App\Filament\Company\Resources\FinancialEntries\Pages\ListFinancialEntries;
use App\Models\FinancialEntry;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class FinancialEntryResource extends Resource
{
    protected static ?string $model = FinancialEntry::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'receitas-e-despesas';

    protected static ?string $modelLabel = 'lançamento financeiro';

    protected static ?string $pluralModelLabel = 'receitas e despesas';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Movimentação')->columnSpanFull()->columns(2)->schema([
                Select::make('type')->label('Tipo')->options(FinancialCategoryType::class)->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('financial_category_id', null)),
                Select::make('financial_category_id')->label('Categoria')
                    ->relationship('category', 'name', modifyQueryUsing: fn (Builder $query, Get $get) => $query
                        ->where('is_active', true)->where('type', $get('type') ?? ''))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                Select::make('branch_id')->label('Unidade')
                    ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query) => $query->withoutTrashed()->where('is_active', true))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                Select::make('payment_method_id')->label('Método de pagamento')
                    ->relationship('paymentMethod', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                TextInput::make('amount')->label('Valor')->inputMode('decimal')->required()
                    ->prefix(fn () => app(TenantContext::class)->get()?->currency),
                DatePicker::make('occurred_on')->label('Data da movimentação')->required()
                    ->default(fn () => CarbonImmutable::now(app(TenantContext::class)->get()?->timezone)->toDateString()),
                TextInput::make('description')->label('Descrição')->required()->maxLength(255)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withExists(['obligation', 'inventoryOrder', 'clubCycle']))
            ->columns([
                TextColumn::make('occurred_on')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('description')->label('Descrição')->searchable()->wrap(),
                TextColumn::make('type')->label('Tipo')->badge()->sortable(),
                TextColumn::make('amount')->label('Valor')->money(fn (FinancialEntry $record) => $record->currency, locale: 'pt_BR')->sortable(),
                TextColumn::make('couponRedemption.code')->label('Cupom')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('couponRedemption.discount_amount')->label('Desconto')
                    ->money(fn (FinancialEntry $record): string => $record->currency, locale: 'pt_BR')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('category.name')->label('Categoria'),
                TextColumn::make('branch.name')->label('Unidade'),
                TextColumn::make('paymentMethod.name')->label('Pagamento')->toggleable(),
                TextColumn::make('voided_at')->label('Cancelado em')->dateTime('d/m/Y H:i', fn () => app(TenantContext::class)->get()?->timezone)->placeholder('—'),
                TextColumn::make('void_reason')->label('Motivo do cancelamento')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(FinancialCategoryType::class),
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
                TernaryFilter::make('voided_at')->label('Situação')->nullable()->trueLabel('Cancelados')->falseLabel('Registrados'),
            ])
            ->recordActions([
                Action::make('void')->label('Cancelar')->color('danger')->icon(Heroicon::OutlinedXCircle)
                    ->authorize(fn (?FinancialEntry $record) => $record !== null && Gate::allows('void', $record))
                    ->visible(fn (?FinancialEntry $record) => $record !== null && $record->voided_at === null && ! $record->obligation_exists && ! $record->inventory_order_exists && ! $record->club_cycle_exists && $record->appointment_id === null && $record->commission_id === null)
                    ->modalHeading('Cancelar lançamento')
                    ->modalSubmitActionLabel('Confirmar cancelamento')
                    ->schema([Textarea::make('reason')->label('Motivo do cancelamento')->required()->maxLength(255)])
                    ->successNotificationTitle('Lançamento cancelado')
                    ->action(function (FinancialEntry $record, array $data, Action $action): void {
                        try {
                            app(VoidFinancialEntry::class)->handle($record, $data['reason']);
                        } catch (ValidationException $exception) {
                            $path = 'mountedActions.'.$action->getNestingIndex().'.data.reason';

                            throw ValidationException::withMessages([$path => $exception->errors()['reason']]);
                        }
                    }),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('occurred_on')->orderByDesc('id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFinancialEntries::route('/'),
            'create' => CreateFinancialEntry::route('/criar'),
        ];
    }
}
