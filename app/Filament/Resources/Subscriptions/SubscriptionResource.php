<?php

namespace App\Filament\Resources\Subscriptions;

use App\Actions\SubscriptionCheckouts\ManageSubscriptionCheckout;
use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\ChangeSubscriptionPlan;
use App\Actions\Subscriptions\ReactivateSubscription;
use App\Actions\Subscriptions\RequireSubscriptionPayment;
use App\Actions\Tenants\UpdateTenant;
use App\Enums\PlanChangeTiming;
use App\Enums\SubscriptionBillingStatus;
use App\Enums\SubscriptionCheckoutStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Resources\Subscriptions\Pages\CreateSubscription;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Payments\StripeCheckout;
use App\Services\Subscriptions\SubscriptionBilling;
use App\Support\Tenancy\TenantScope;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static ?string $slug = 'assinaturas';

    protected static ?string $modelLabel = 'assinatura SaaS';

    protected static ?string $pluralModelLabel = 'assinaturas SaaS';

    protected static string|UnitEnum|null $navigationGroup = 'Comercialização';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function getEloquentQuery(): Builder
    {
        Gate::authorize('viewAny', Subscription::class);

        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with([
            'tenant',
            'checkouts' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)
                ->where('live_mode', (bool) config('stripe.live_mode'))->latest('id')->limit(1),
            'incomingPlanChange' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
            'incomingPlanChange.source' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
        ])->withExists([
            'confirmedPayments' => fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class),
            'immediatePlanChange' => fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contrato')->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                Select::make('tenant_id')->label('Empresa')->required()->searchable()
                    ->relationship('tenant', 'name', modifyQueryUsing: fn (Builder $query) => $query
                        ->withoutTrashed()->where('status', TenantStatus::Active->value))
                    ->saveRelationshipsUsing(null),
                Select::make('plan_id')->label('Plano')->required()->searchable()
                    ->relationship('plan', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->getOptionLabelFromRecordUsing(fn (Plan $record): string => self::planLabel($record))
                    ->saveRelationshipsUsing(null),
                DatePicker::make('starts_on')->label('Início da vigência')->helperText('Em branco, começa hoje no fuso da empresa.'),
                Toggle::make('require_payment')->label('Exigir pagamento para manter o acesso')->default(false)
                    ->helperText('Após a tolerância, somente pagamento confirmado em produção libera a cobrança.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tenant.name')->label('Empresa')->searchable(),
                TextColumn::make('plan_name')->label('Plano contratado')->searchable(),
                TextColumn::make('billing_interval')->label('Periodicidade')->badge(),
                TextColumn::make('price')->label('Preço por período')
                    ->money(fn (Subscription $record): string => $record->currency, locale: 'pt_BR'),
                TextColumn::make('tenant.trial_ends_at')->label('Fim do teste')
                    ->dateTime('d/m/Y H:i', fn (Subscription $record): string => $record->tenant->timezone)
                    ->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('starts_on')->label('Início')->date('d/m/Y')->sortable(),
                TextColumn::make('ends_on')->label('Expira em')->date('d/m/Y')->sortable(),
                TextColumn::make('status')->label('Situação')->badge()->state(fn (Subscription $record): SubscriptionStatus => $record->status()),
                TextColumn::make('canceled_at')->label('Cancelada em')->dateTime('d/m/Y H:i', fn (Subscription $record): string => $record->tenant->timezone)
                    ->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('incomingPlanChange.source.plan_name')->label('Plano anterior')->toggleable(),
                TextColumn::make('incomingPlanChange.timing')->label('Efetivação da troca')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('incomingPlanChange.reason')->label('Motivo da troca')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_due_on')->label('Prazo de pagamento')->date('d/m/Y')->placeholder('—')->sortable(),
                TextColumn::make('billing_status')->label('Controle de cobrança')->badge()
                    ->state(fn (Subscription $record): SubscriptionBillingStatus => app(SubscriptionBilling::class)->status($record)),
                TextColumn::make('checkout_status')->label('Pagamento')->badge()->placeholder('—')
                    ->state(fn (Subscription $record): ?SubscriptionCheckoutStatus => $record->checkouts->first()?->status),
                TextColumn::make('checkout_reference')->label('Referência Stripe')
                    ->state(fn (Subscription $record): ?string => $record->checkouts->first()?->reference)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cancel_reason')->label('Motivo do cancelamento')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                self::reactivateAction(),
                self::adjustTrialAction(),
                self::changePlanAction(),
                self::requirePaymentAction(),
                self::checkoutActions(),
                Action::make('cancel')->label('Cancelar')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->authorize(fn (Subscription $record): bool => Gate::allows('cancel', $record))
                    ->visible(fn (Subscription $record): bool => in_array($record->status(), [SubscriptionStatus::Scheduled, SubscriptionStatus::Active], true))
                    ->modalHeading('Cancelar assinatura')
                    ->modalDescription('O cancelamento encerra a vigência imediatamente e preserva o histórico.')
                    ->modalSubmitActionLabel('Confirmar cancelamento')
                    ->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(255)])
                    ->successNotificationTitle('Assinatura cancelada')
                    ->action(function (Subscription $record, array $data, Action $action): void {
                        try {
                            app(CancelSubscription::class)->handle($record, $data['reason']);
                        } catch (ValidationException $exception) {
                            $path = 'mountedActions.'.$action->getNestingIndex().'.data.reason';

                            throw ValidationException::withMessages([$path => $exception->errors()['reason']]);
                        }
                    }),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('starts_on')->orderByDesc('id'));
    }

    private static function reactivateAction(): Action
    {
        return Action::make('reactivate')->label('Reativar')->icon(Heroicon::OutlinedArrowPath)
            ->authorize(fn (Subscription $record): bool => Gate::allows('reactivate', $record))
            ->visible(fn (Subscription $record): bool => $record->canceled_at !== null
                && ! $record->tenant->trashed() && $record->tenant->isActive()
                && CarbonImmutable::now($record->tenant->timezone)->toDateString() < $record->ends_on->toDateString())
            ->modalHeading('Reativar assinatura')
            ->modalDescription('A assinatura retoma as datas e as condições de pagamento originais.')
            ->schema([Textarea::make('reason')->label('Motivo')->required()->maxLength(255)])
            ->successNotificationTitle('Assinatura reativada')
            ->action(function (Subscription $record, array $data, Action $action): void {
                try {
                    app(ReactivateSubscription::class)->handle($record, $data['reason']);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([
                        'mountedActions.'.$action->getNestingIndex().'.data.reason' => $exception->errors()['reason'],
                    ]);
                }
            });
    }

    private static function adjustTrialAction(): Action
    {
        return Action::make('adjustTrial')->label('Ajustar período de teste')->icon(Heroicon::OutlinedClock)
            ->authorize(fn (Subscription $record): bool => Gate::allows('update', $record->tenant))
            ->visible(fn (Subscription $record): bool => ! $record->tenant->trashed())
            ->modalHeading('Ajustar período de teste da empresa')
            ->fillForm(fn (Subscription $record): array => ['trial_ends_at' => $record->tenant->trial_ends_at?->toDateTimeString()])
            ->schema([
                DateTimePicker::make('trial_ends_at')->label('Fim do período de teste')
                    ->timezone(fn (Subscription $record): string => $record->tenant->timezone)
                    ->helperText('Informe a data e a hora no fuso da empresa.')
                    ->seconds(false)->native(false)->required(),
            ])
            ->successNotificationTitle('Período de teste atualizado')
            ->action(function (Subscription $record, array $data, Action $action): void {
                $tenant = $record->tenant;
                Gate::authorize('update', $tenant);
                abort_if($tenant->trashed(), 404);

                try {
                    app(UpdateTenant::class)->handle($tenant, ['trial_ends_at' => $data['trial_ends_at']]);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([
                        'mountedActions.'.$action->getNestingIndex().'.data.trial_ends_at' => $exception->errors()['data.trial_ends_at'],
                    ]);
                }
            });
    }

    private static function requirePaymentAction(): Action
    {
        return Action::make('requirePayment')->label('Exigir pagamento')->icon(Heroicon::OutlinedLockClosed)
            ->authorize(fn (Subscription $record): bool => Gate::allows('manageCheckout', $record))
            ->visible(fn (Subscription $record): bool => $record->payment_due_on === null
                && in_array($record->status(), [SubscriptionStatus::Active, SubscriptionStatus::Scheduled], true))
            ->requiresConfirmation()
            ->modalHeading('Exigir pagamento da assinatura')
            ->modalDescription('O acesso será bloqueado ao fim da tolerância se a assinatura continuar sem pagamento confirmado em produção.')
            ->modalSubmitActionLabel('Ativar controle')
            ->action(function (Subscription $record, Action $action): void {
                try {
                    $subscription = app(RequireSubscriptionPayment::class)->handle($record);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Controle indisponível')
                        ->body($exception->validator->errors()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Controle ativado')
                    ->body('Prazo de pagamento em '.$subscription->payment_due_on->format('d/m/Y').'.')->send();
            });
    }

    private static function checkoutActions(): ActionGroup
    {
        return ActionGroup::make([
            self::checkoutAction('create', 'Gerar link Stripe')
                ->visible(fn (Subscription $record): bool => in_array($record->status(), [SubscriptionStatus::Scheduled, SubscriptionStatus::Active], true)
                    && in_array($record->checkouts->first()?->status, [null, SubscriptionCheckoutStatus::Creating, SubscriptionCheckoutStatus::Expired], true)),
            Action::make('openCheckout')->label('Abrir link Stripe')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->authorize(fn (Subscription $record): bool => Gate::allows('manageCheckout', $record))
                ->visible(fn (Subscription $record): bool => $record->checkouts->first()?->status === SubscriptionCheckoutStatus::Open
                    && $record->checkouts->first()->expires_at->isFuture())
                ->url(fn (Subscription $record): ?string => $record->checkouts->first()?->checkout_url, shouldOpenInNewTab: true),
            self::checkoutAction('recover', 'Vincular sessão Stripe')
                ->visible(fn (Subscription $record): bool => $record->checkouts->first()?->status === SubscriptionCheckoutStatus::Creating)
                ->schema([TextInput::make('session_id')->label('ID da sessão Stripe')->required()->maxLength(255)]),
            self::checkoutAction('refresh', 'Consultar pagamento')
                ->visible(fn (Subscription $record): bool => in_array($record->checkouts->first()?->status, [
                    SubscriptionCheckoutStatus::Open, SubscriptionCheckoutStatus::Processing,
                ], true)),
            self::checkoutAction('expire', 'Expirar link')
                ->visible(fn (Subscription $record): bool => $record->checkouts->first()?->status === SubscriptionCheckoutStatus::Open)
                ->color('danger')->requiresConfirmation(),
        ])->label('Stripe')->icon(Heroicon::OutlinedCreditCard)
            ->visible(fn (): bool => app(StripeCheckout::class)->isEnabled());
    }

    private static function checkoutAction(string $operation, string $label): Action
    {
        return Action::make($operation.'Checkout')->label($label)
            ->authorize(fn (Subscription $record): bool => Gate::allows('manageCheckout', $record))
            ->action(function (Subscription $record, Action $action, array $data) use ($operation): void {
                try {
                    $service = app(ManageSubscriptionCheckout::class);
                    $checkout = $operation === 'recover'
                        ? $service->recover($record, $data['session_id'] ?? '')
                        : $service->{$operation}($record);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Operação indisponível')
                        ->body($exception->validator->errors()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title($checkout->status->getLabel())->send();
            });
    }

    private static function changePlanAction(): Action
    {
        return Action::make('changePlan')->label('Trocar plano')->icon(Heroicon::OutlinedArrowsRightLeft)
            ->authorize(fn (Subscription $record): bool => Gate::allows('changePlan', $record))
            ->visible(fn (Subscription $record): bool => $record->status() === SubscriptionStatus::Active)
            ->modalHeading('Trocar plano')
            ->modalDescription('A nova assinatura inicia hoje ou na data de vencimento da assinatura atual.')
            ->modalSubmitActionLabel('Registrar troca')
            ->schema([
                Select::make('plan_id')->label('Novo plano')->required()->searchable()
                    ->options(fn (Select $component): array => $component->getSearchResults(''))
                    ->getSearchResultsUsing(fn (string $search, Subscription $record): array => Plan::query()
                        ->where('is_active', true)->whereKeyNot($record->plan_id)->whereLike('name', '%'.$search.'%')
                        ->orderBy('name')->limit(30)->get()->mapWithKeys(fn (Plan $plan): array => [$plan->id => self::planLabel($plan)])->all())
                    ->getOptionLabelUsing(function ($value, Subscription $record): ?string {
                        $plan = filter_var($value, FILTER_VALIDATE_INT) !== false
                            ? Plan::query()->where('is_active', true)->whereKeyNot($record->plan_id)->find($value)
                            : null;

                        return $plan === null ? null : self::planLabel($plan);
                    }),
                Select::make('timing')->label('Início da troca')->options(PlanChangeTiming::class)
                    ->default(PlanChangeTiming::AtEnd->value)->required(),
                Textarea::make('reason')->label('Motivo')->required()->maxLength(255),
                Hidden::make('request_id')->default(fn (): string => (string) Str::uuid()),
            ])
            ->successNotificationTitle('Troca de plano registrada')
            ->action(function (Subscription $record, array $data, Action $action): void {
                try {
                    app(ChangeSubscriptionPlan::class)->handle($record, $data, $data['request_id'] ?? '');
                } catch (ValidationException $exception) {
                    $prefix = 'mountedActions.'.$action->getNestingIndex().'.data.';
                    $errors = collect($exception->errors())
                        ->mapWithKeys(fn (array $messages, string $field): array => [$prefix.Str::after($field, 'data.') => $messages]);

                    throw ValidationException::withMessages($errors->all());
                }
            });
    }

    private static function planLabel(Plan $plan): string
    {
        return sprintf('%s · %s · %s', $plan->name, $plan->billing_interval->getLabel(),
            Number::currency($plan->price, in: Plan::CURRENCY, locale: 'pt_BR'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'create' => CreateSubscription::route('/create'),
        ];
    }
}
