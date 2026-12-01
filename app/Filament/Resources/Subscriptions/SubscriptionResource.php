<?php

namespace App\Filament\Resources\Subscriptions;

use App\Actions\Subscriptions\CancelSubscription;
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

        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant');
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
                    ->getOptionLabelFromRecordUsing(fn (Plan $record): string => sprintf(
                        '%s · %s · %s', $record->name, $record->billing_interval->getLabel(),
                        Number::currency($record->price, in: Plan::CURRENCY, locale: 'pt_BR'),
                    ))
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
                TextColumn::make('cancel_reason')->label('Motivo do cancelamento')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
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

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'create' => CreateSubscription::route('/create'),
        ];
    }
}
