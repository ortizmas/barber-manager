<?php

namespace App\Filament\Resources\Tenants\Tables;

use App\Enums\TenantStatus;
use App\Filament\Shared\Dashboard;
use App\Models\SupportSession;
use App\Models\Tenant;
use App\Services\Support\CompanySupport;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->searchPlaceholder('Buscar empresas')
            ->columns([
                TextColumn::make('name')
                    ->label('Empresa')
                    ->weight('semibold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Situação')
                    ->badge(),
                TextColumn::make('branches_count')
                    ->label('Unidades')
                    ->alignCenter(),
                TextColumn::make('users_count')
                    ->label('Usuários')
                    ->alignCenter(),
                TextColumn::make('trial_status')->label('Período de teste')->badge()
                    ->state(fn (Tenant $record): string => match (true) {
                        $record->trial_ends_at === null => 'Sem teste',
                        $record->isOnTrial() => 'Em teste',
                        default => 'Expirado',
                    }),
                TextColumn::make('trial_ends_at')
                    ->label('Fim do teste')
                    ->dateTime('d/m/Y H:i', fn (Tenant $record): string => $record->timezone)
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Criada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('status')
                    ->label('Situação')
                    ->options(TenantStatus::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                self::supportAction(),
                Action::make('supportHistory')
                    ->label('Histórico de suporte')
                    ->icon(Heroicon::OutlinedClock)
                    ->authorize('view')
                    ->modalContent(fn (Tenant $record) => view('filament.support.history', [
                        'sessions' => SupportSession::query()->whereBelongsTo($record)
                            ->with(['master', 'user'])->latest('id')->limit(20)->get(),
                        'timezone' => $record->timezone,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->authorizeIndividualRecords('forceDelete'),
                ]),
            ]);
    }

    private static function supportAction(): Action
    {
        return Action::make('support')
            ->label('Acessar em suporte')
            ->icon(Heroicon::OutlinedLifebuoy)
            ->authorize('support')
            ->modalDescription('A sessão dura até 30 minutos e segue as permissões da conta selecionada. O acesso será registrado.')
            ->modalSubmitActionLabel('Iniciar suporte')
            ->schema([
                Select::make('user_id')
                    ->label('Usuário da empresa')
                    ->required()
                    ->searchable()
                    ->options(fn (Tenant $record): array => $record->users()->where('is_active', true)
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getSearchResultsUsing(fn (Tenant $record, string $search): array => $record->users()
                        ->where('is_active', true)->whereLike('name', '%'.$search.'%')
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn (Tenant $record, $value): ?string => $record->users()
                        ->where('is_active', true)->whereKey($value)->value('name')),
                TextInput::make('current_password')->label('Sua senha atual')->password()->required()->maxLength(255),
                Textarea::make('reason')->label('Motivo do acesso')->required()->minLength(5)->maxLength(255),
            ])
            ->action(function (Action $action, Tenant $record, array $data, Schema $schema): void {
                try {
                    app(CompanySupport::class)->start($record, $data);
                } catch (ValidationException $exception) {
                    $schema->fill([...$data, 'current_password' => null]);
                    throw ValidationException::withMessages(collect($exception->errors())
                        ->mapWithKeys(fn (array $messages, string $field): array => [
                            $schema->getStatePath().'.'.$field => $messages,
                        ])->all());
                }

                $action->successRedirectUrl(Dashboard::getUrl(panel: 'app', tenant: $record));
            });
    }
}
