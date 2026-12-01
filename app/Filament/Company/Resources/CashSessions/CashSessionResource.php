<?php

namespace App\Filament\Company\Resources\CashSessions;

use App\Actions\CashSessions\CloseCashSession;
use App\Filament\Company\Resources\CashSessions\Pages\CreateCashSession;
use App\Filament\Company\Resources\CashSessions\Pages\ListCashSessions;
use App\Models\CashSession;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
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

class CashSessionResource extends Resource
{
    protected static ?string $model = CashSession::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'caixa';

    protected static ?string $modelLabel = 'caixa';

    protected static ?string $pluralModelLabel = 'caixas';

    protected static ?string $navigationLabel = 'Caixa';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Abertura de caixa')->columnSpanFull()->columns(2)->schema([
                Select::make('branch_id')->label('Unidade')
                    ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query) => $query->withoutTrashed()->where('is_active', true))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                TextInput::make('opening_amount')->label('Saldo inicial')->inputMode('decimal')
                    ->prefix(fn () => app(TenantContext::class)->get()?->currency)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('branch.name')->label('Unidade'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->state(fn (CashSession $record): string => $record->closed_at === null ? 'Aberto' : 'Fechado'),
                TextColumn::make('opened_at')->label('Abertura')->dateTime('d/m/Y H:i', fn () => app(TenantContext::class)->get()?->timezone)->sortable(),
                TextColumn::make('closed_at')->label('Fechamento')->dateTime('d/m/Y H:i', fn () => app(TenantContext::class)->get()?->timezone)->placeholder('—'),
                TextColumn::make('opening_amount')->label('Saldo inicial')->money(fn (CashSession $record) => $record->currency, locale: 'pt_BR'),
                TextColumn::make('expected_amount')->label('Saldo esperado')->money(fn (CashSession $record) => $record->currency, locale: 'pt_BR')->placeholder('—'),
                TextColumn::make('counted_amount')->label('Valor contado')->money(fn (CashSession $record) => $record->currency, locale: 'pt_BR')->placeholder('—'),
                TextColumn::make('difference_amount')->label('Diferença')->money(fn (CashSession $record) => $record->currency, locale: 'pt_BR')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
                TernaryFilter::make('closed_at')->label('Situação')->nullable()->trueLabel('Fechados')->falseLabel('Abertos'),
            ])
            ->recordActions([
                Action::make('close')->label('Fechar caixa')
                    ->authorize(fn (?CashSession $record) => $record !== null && Gate::allows('close', $record))
                    ->visible(fn (?CashSession $record) => $record !== null && $record->closed_at === null)
                    ->schema([
                        TextInput::make('counted_amount')->label('Valor contado')->inputMode('decimal')
                            ->prefix(fn (CashSession $record) => $record->currency)->required(),
                    ])
                    ->modalSubmitActionLabel('Confirmar fechamento')
                    ->successNotificationTitle('Caixa fechado')
                    ->action(function (CashSession $record, array $data, Action $action): void {
                        try {
                            app(CloseCashSession::class)->handle($record, $data['counted_amount']);
                        } catch (ValidationException $exception) {
                            $path = 'mountedActions.'.$action->getNestingIndex().'.';
                            $errors = collect($exception->errors())->mapWithKeys(fn ($messages, $key) => [$path.$key => $messages]);

                            throw ValidationException::withMessages($errors->all());
                        }
                    }),
            ])
            ->defaultSort('opened_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashSessions::route('/'),
            'create' => CreateCashSession::route('/abrir'),
        ];
    }
}
