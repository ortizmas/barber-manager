<?php

namespace App\Filament\Resources\Subscriptions;

use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\ChangeSubscriptionPlan;
use App\Enums\PlanChangeTiming;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Resources\Subscriptions\Pages\CreateSubscription;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Tenancy\TenantScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
            'incomingPlanChange' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
            'incomingPlanChange.source' => fn ($query) => $query->withoutGlobalScope(TenantScope::class),
        ])->withExists([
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
                TextColumn::make('starts_on')->label('Início')->date('d/m/Y')->sortable(),
                TextColumn::make('ends_on')->label('Expira em')->date('d/m/Y')->sortable(),
                TextColumn::make('status')->label('Situação')->badge()->state(fn (Subscription $record): SubscriptionStatus => $record->status()),
                TextColumn::make('canceled_at')->label('Cancelada em')->dateTime('d/m/Y H:i', fn (Subscription $record): string => $record->tenant->timezone)
                    ->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('incomingPlanChange.source.plan_name')->label('Plano anterior')->toggleable(),
                TextColumn::make('incomingPlanChange.timing')->label('Efetivação da troca')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('incomingPlanChange.reason')->label('Motivo da troca')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cancel_reason')->label('Motivo do cancelamento')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                self::changePlanAction(),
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
