<?php

namespace App\Filament\Company\Resources\Commissions;

use App\Actions\FinancialEntries\RecordFinancialEntry;
use App\Enums\FinancialCategoryType;
use App\Filament\Company\Resources\Commissions\Pages\ListCommissions;
use App\Models\Commission;
use App\Models\FinancialCategory;
use App\Models\PaymentMethod;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class CommissionResource extends Resource
{
    protected static ?string $model = Commission::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'comissoes';

    protected static ?string $modelLabel = 'comissão';

    protected static ?string $pluralModelLabel = 'comissões';

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withExists('payment'))
            ->columns([
                TextColumn::make('professional.name')->label('Profissional')->searchable(),
                TextColumn::make('financialEntry.appointment_id')->label('Atendimento'),
                TextColumn::make('earned_at')->label('Gerada em')
                    ->dateTime('d/m/Y H:i', fn () => app(TenantContext::class)->get()?->timezone)->sortable(),
                TextColumn::make('base_amount')->label('Valor recebido')->money(fn (Commission $record) => $record->currency, locale: 'pt_BR'),
                TextColumn::make('rate')->label('Percentual')->numeric(decimalPlaces: 2, locale: 'pt_BR')->suffix('%'),
                TextColumn::make('amount')->label('Comissão')->money(fn (Commission $record) => $record->currency, locale: 'pt_BR')->sortable(),
                TextColumn::make('payment_status')->label('Situação')->badge()
                    ->state(fn (Commission $record): string => $record->payment_exists ? 'Paga' : 'Pendente'),
                TextColumn::make('payment.occurred_on')->label('Data do pagamento')->date('d/m/Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('professional_id')->label('Profissional')->relationship('professional', 'name')->searchable(),
                SelectFilter::make('payment_status')->label('Situação')->options(['pending' => 'Pendentes', 'paid' => 'Pagas'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'pending' => $query->doesntHave('payment'),
                        'paid' => $query->has('payment'),
                        default => $query,
                    }),
            ])
            ->recordActions([static::payAction()])
            ->defaultSort('earned_at', 'desc');
    }

    private static function payAction(): Action
    {
        return Action::make('pay')->label('Registrar pagamento')
            ->authorize(fn (?Commission $record) => $record !== null && Gate::allows('pay', $record))
            ->visible(fn (?Commission $record) => $record !== null && ! $record->payment_exists)
            ->modalHeading('Pagar comissão')
            ->modalDescription(fn (Commission $record): string => 'Valor da comissão: '.Number::currency($record->amount, in: $record->currency, locale: 'pt_BR'))
            ->modalSubmitActionLabel('Confirmar pagamento')
            ->schema([
                static::paymentSelect('financial_category_id', 'Categoria de despesa', fn () => FinancialCategory::query()
                    ->where('is_active', true)->where('type', FinancialCategoryType::Expense->value)),
                static::paymentSelect('payment_method_id', 'Método de pagamento', fn () => PaymentMethod::query()->where('is_active', true)),
            ])
            ->successNotificationTitle('Pagamento registrado')
            ->action(function (Commission $record, array $data, Action $action): void {
                try {
                    app(RecordFinancialEntry::class)->forCommission($record, $data);
                } catch (ValidationException $exception) {
                    $path = 'mountedActions.'.$action->getNestingIndex().'.';
                    $errors = collect($exception->errors())->mapWithKeys(fn ($messages, $field) => [$path.$field => $messages]);

                    throw ValidationException::withMessages($errors->all());
                }
            });
    }

    private static function paymentSelect(string $name, string $label, Closure $query): Select
    {
        return Select::make($name)->label($label)->searchable()->required()
            ->options(fn () => $query()->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getSearchResultsUsing(fn (string $search) => $query()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getOptionLabelUsing(fn ($value) => filter_var($value, FILTER_VALIDATE_INT) !== false
                ? $query()->whereKey($value)->value('name') : null);
    }

    public static function getPages(): array
    {
        return ['index' => ListCommissions::route('/')];
    }
}
