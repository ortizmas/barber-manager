<?php

namespace App\Filament\Company\Resources\FinancialObligations;

use App\Actions\FinancialObligations\ResolveFinancialObligation;
use App\Enums\FinancialCategoryType;
use App\Filament\Company\Resources\FinancialObligations\Pages\CreateFinancialObligation;
use App\Filament\Company\Resources\FinancialObligations\Pages\ListFinancialObligations;
use App\Models\FinancialObligation;
use App\Models\PaymentMethod;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class FinancialObligationResource extends Resource
{
    protected static ?string $model = FinancialObligation::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'contas-a-pagar-e-receber';

    protected static ?string $modelLabel = 'conta financeira';

    protected static ?string $pluralModelLabel = 'contas a pagar e receber';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Conta')->columnSpanFull()->columns(2)->schema([
                Select::make('type')->label('Tipo')->options(FinancialCategoryType::class)->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('financial_category_id', null)),
                Select::make('financial_category_id')->label('Categoria')
                    ->relationship('category', 'name', modifyQueryUsing: fn (Builder $query, Get $get) => $query
                        ->where('is_active', true)->where('type', $get('type') ?? ''))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                Select::make('branch_id')->label('Unidade')
                    ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query) => $query->withoutTrashed()->where('is_active', true))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                TextInput::make('amount')->label('Valor')->inputMode('decimal')->required()
                    ->prefix(fn () => app(TenantContext::class)->get()?->currency),
                DatePicker::make('due_on')->label('Vencimento')->required(),
                TextInput::make('description')->label('Descrição')->required()->maxLength(255)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('due_on')->label('Vencimento')->date('d/m/Y')->sortable(),
                TextColumn::make('description')->label('Descrição')->searchable()->wrap(),
                TextColumn::make('type')->label('Tipo')->badge()->sortable(),
                TextColumn::make('amount')->label('Valor')->money(fn (FinancialObligation $record) => $record->currency, locale: 'pt_BR')->sortable(),
                TextColumn::make('category.name')->label('Categoria'),
                TextColumn::make('branch.name')->label('Unidade'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->state(fn (FinancialObligation $record): string => match (true) {
                        $record->canceled_at !== null => 'Cancelada',
                        $record->financial_entry_id !== null => 'Baixada',
                        $record->due_on->toDateString() < static::today() => 'Vencida',
                        default => 'Em aberto',
                    }),
                TextColumn::make('financialEntry.occurred_on')->label('Data da baixa')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('cancel_reason')->label('Motivo do cancelamento')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(FinancialCategoryType::class),
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
                SelectFilter::make('status')->label('Situação')
                    ->options(['open' => 'Em aberto', 'overdue' => 'Vencidas', 'settled' => 'Baixadas', 'canceled' => 'Canceladas'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'open' => $query->whereNull(['financial_entry_id', 'canceled_at'])->where('due_on', '>=', static::today()),
                        'overdue' => $query->whereNull(['financial_entry_id', 'canceled_at'])->where('due_on', '<', static::today()),
                        'settled' => $query->whereNotNull('financial_entry_id'),
                        'canceled' => $query->whereNotNull('canceled_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                static::resolutionAction('settle', 'Dar baixa')
                    ->schema([
                        Select::make('payment_method_id')->label('Método de pagamento')->required()
                            ->searchable()
                            ->options(fn (Select $component): array => $component->getSearchResults(''))
                            ->getSearchResultsUsing(fn (string $search): array => PaymentMethod::query()
                                ->where('is_active', true)->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                            ->getOptionLabelUsing(fn ($value) => PaymentMethod::query()->where('is_active', true)->whereKey($value)->value('name')),
                        DatePicker::make('occurred_on')->label('Data da baixa')->default(fn () => static::today())->required(),
                    ])
                    ->successNotificationTitle('Conta baixada'),
                static::resolutionAction('cancel', 'Cancelar conta')->color('danger')
                    ->schema([Textarea::make('reason')->label('Motivo do cancelamento')->required()->maxLength(255)])
                    ->successNotificationTitle('Conta cancelada'),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderBy('due_on')->orderBy('id'));
    }

    private static function resolutionAction(string $name, string $label): Action
    {
        return Action::make($name)->label($label)
            ->authorize(fn (?FinancialObligation $record) => $record !== null && Gate::allows('update', $record))
            ->visible(fn (?FinancialObligation $record) => $record?->isOpen() === true)
            ->action(function (FinancialObligation $record, array $data, Action $action) use ($name): void {
                $resolve = app(ResolveFinancialObligation::class);
                try {
                    if ($name === 'settle') {
                        $resolve->settle($record, $data);
                    } else {
                        $resolve->cancel($record, $data['reason']);
                    }
                } catch (ValidationException $exception) {
                    $path = 'mountedActions.'.$action->getNestingIndex();
                    $errors = collect($exception->errors())->mapWithKeys(fn ($messages, $field) => [$path.'.'.$field => $messages]);

                    throw ValidationException::withMessages($errors->all());
                }
            });
    }

    private static function today(): string
    {
        return CarbonImmutable::now(app(TenantContext::class)->get()?->timezone)->toDateString();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFinancialObligations::route('/'),
            'create' => CreateFinancialObligation::route('/criar'),
        ];
    }
}
