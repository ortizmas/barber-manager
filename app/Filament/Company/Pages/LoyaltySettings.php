<?php

namespace App\Filament\Company\Pages;

use App\Actions\Loyalty\RedeemLoyaltyReward;
use App\Actions\Loyalty\SaveLoyaltyProgram;
use App\Models\Customer;
use App\Models\LoyaltyMovement;
use App\Models\LoyaltyProgram;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use UnitEnum;

class LoyaltySettings extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'programa-de-fidelidade';

    protected static ?string $title = 'Programa de fidelidade';

    protected static string|UnitEnum|null $navigationGroup = 'Fidelidade';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.company.pages.loyalty-settings';

    public array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows('manage', LoyaltyProgram::class);
    }

    public function mount(): void
    {
        $this->programForm->fill($this->program?->only([
            'is_enabled', 'points_per_transaction', 'reward_points', 'reward_name',
        ]));
    }

    public function programForm(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'sm' => 2])->components([
            Toggle::make('is_enabled')->label('Programa ativo')->default(false)->columnSpanFull(),
            TextInput::make('points_per_transaction')->label('Pontos por operação')
                ->helperText('Aplicados a cada atendimento pago ou venda com cliente identificado.')
                ->integer()->minValue(1)->maxValue(SaveLoyaltyProgram::MAX_POINTS)->default(1)->required(),
            TextInput::make('reward_points')->label('Pontos para resgate')
                ->integer()->minValue(1)->maxValue(SaveLoyaltyProgram::MAX_POINTS)->default(10)->required(),
            TextInput::make('reward_name')->label('Recompensa')->maxLength(SaveLoyaltyProgram::MAX_REWARD_LENGTH)
                ->required()->columnSpanFull(),
        ]);
    }

    public function save(): void
    {
        app(SaveLoyaltyProgram::class)->handle($this->programForm->getState());
        unset($this->program);

        Notification::make()->success()->title('Programa atualizado')->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pontos por cliente')
            ->query(fn (): Builder => $this->balanceQuery())
            ->columns([
                TextColumn::make('name')->label('Cliente')->searchable()->sortable(),
                TextColumn::make('loyalty_balance')->label('Saldo de pontos')->sortable(),
            ])
            ->recordActions([
                Action::make('redeem')->label('Resgatar')->icon(Heroicon::OutlinedGift)
                    ->authorize(fn (): bool => static::canAccess())
                    ->visible(fn (Customer $record): bool => $this->program?->is_enabled
                        && $record->is_active && $record->loyalty_balance >= $this->program->reward_points)
                    ->requiresConfirmation()
                    ->modalHeading('Confirmar resgate')
                    ->modalDescription(fn (Customer $record): string => sprintf(
                        'Registrar a entrega de %s para %s e debitar %d pontos.',
                        $this->program?->reward_name,
                        $record->name,
                        $this->program?->reward_points,
                    ))
                    ->modalSubmitActionLabel('Confirmar resgate')
                    ->schema([
                        Hidden::make('request_id')->default(fn (): string => (string) Str::uuid()),
                        Hidden::make('reward_name')->default(fn (): ?string => $this->program?->reward_name),
                        Hidden::make('reward_points')->default(fn (): ?int => $this->program?->reward_points),
                    ])
                    ->action(function (Customer $record, array $data, Action $action): void {
                        try {
                            app(RedeemLoyaltyReward::class)->handle($record->id, $data);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Resgate não registrado')
                                ->body($exception->validator->errors()->first())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title('Resgate registrado')->send();
                    }),
            ])
            ->defaultSort('name')
            ->emptyStateHeading('Nenhum cliente encontrado');
    }

    #[Computed]
    public function program(): ?LoyaltyProgram
    {
        Gate::authorize('manage', LoyaltyProgram::class);

        return LoyaltyProgram::query()->first();
    }

    private function balanceQuery(): Builder
    {
        $totals = LoyaltyMovement::query()->toBase()->select('customer_id')
            ->selectRaw('SUM(points) AS balance')->groupBy('customer_id');

        return Customer::query()
            ->leftJoinSub($totals, 'loyalty_totals', 'loyalty_totals.customer_id', '=', 'customers.id')
            ->select('customers.*')->selectRaw('COALESCE(loyalty_totals.balance, 0) AS loyalty_balance');
    }
}
