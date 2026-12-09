<?php

namespace App\Filament\Company\Resources\Users;

use App\Actions\Users\SaveCompanyUser;
use App\Actions\Users\SendUserInvitation;
use App\Enums\Role;
use App\Filament\Company\Resources\Users\Pages\CreateUser;
use App\Filament\Company\Resources\Users\Pages\EditUser;
use App\Filament\Company\Resources\Users\Pages\ListUsers;
use App\Models\Branch;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Users of the current company, managed from the company panel.
 *
 * Users are not tenant scoped models, so the query is restricted here to the
 * company in the tenant context (and returns nothing without one). Writes go
 * through {@see SaveCompanyUser}; authorization lives in
 * {@see UserPolicy}.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'usuarios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Empresa';

    protected static ?string $navigationLabel = 'Usuários';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'usuário';

    protected static ?string $pluralModelLabel = 'usuários';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        $tenantId = app(TenantContext::class)->id();

        return parent::getEloquentQuery()
            ->when(
                $tenantId === null,
                fn (Builder $query): Builder => $query->whereRaw('1 = 0'),
                fn (Builder $query): Builder => $query->where('tenant_id', $tenantId),
            )
            ->with('roles')
            ->withCount('branches');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados do usuário')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(255),
                    TextInput::make('email')
                        ->label('E-mail')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->disabled(fn (?User $record): bool => $record?->email_verified_at !== null)
                        ->helperText(fn (?User $record): string => $record === null
                            ? 'O usuário receberá um convite neste e-mail para definir a própria senha.'
                            : ($record->email_verified_at === null
                                ? 'Convite pendente. O e-mail ainda pode ser corrigido.'
                                : 'O e-mail não pode ser alterado depois que o convite é aceito.')),
                    Select::make('roles')
                        ->label('Perfis')
                        ->multiple()
                        ->required()
                        ->options(fn (): array => self::assignableRoleOptions())
                        ->helperText('Você só pode atribuir perfis com permissões que você também possui.'),
                    Toggle::make('is_active')
                        ->label('Ativo')
                        ->default(true)
                        ->helperText('Usuários inativos não conseguem entrar no painel.'),
                ]),
            Section::make('Unidades')
                ->columnSpanFull()
                ->schema([
                    Select::make('branch_ids')
                        ->label('Unidades vinculadas')
                        ->multiple()
                        ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->helperText('Deixe em branco para conceder acesso a todas as unidades da empresa.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('roles.name')
                    ->label('Perfis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Role::tryFrom($state)?->label() ?? $state),
                TextColumn::make('branches_count')
                    ->label('Unidades')
                    ->alignCenter()
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? 'Todas' : (string) $state),
                TextColumn::make('email_verified_at')
                    ->label('Convite')
                    ->badge()
                    ->state(fn (User $record): string => $record->email_verified_at === null ? 'Pendente' : 'Aceito')
                    ->color(fn (string $state): string => $state === 'Pendente' ? 'warning' : 'success'),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
                SelectFilter::make('role')
                    ->label('Perfil')
                    ->options(self::companyRoleOptions())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->role($data['value']),
                    )),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resendInvitation')
                    ->label('Reenviar convite')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->authorize(fn (User $record): bool => Gate::allows('update', $record))
                    ->visible(fn (User $record): bool => $record->is_active && $record->email_verified_at === null)
                    ->requiresConfirmation()
                    ->modalHeading('Reenviar convite')
                    ->modalDescription(fn (User $record): string => 'Enviar um novo convite para '.$record->email.'. O link anterior deixa de valer.')
                    ->modalSubmitActionLabel('Reenviar')
                    ->action(function (User $record): void {
                        abort_unless($record->is_active && $record->email_verified_at === null, 403);

                        app(SendUserInvitation::class)->handle($record);

                        Notification::make()->success()->title('Convite reenviado')->send();
                    }),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/criar'),
            'edit' => EditUser::route('/{record}/editar'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function assignableRoleOptions(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [];
        }

        return collect(Role::assignableBy($user))
            ->mapWithKeys(fn (Role $role): array => [$role->value => $role->label()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function companyRoleOptions(): array
    {
        return collect(Role::cases())
            ->reject(fn (Role $role): bool => $role->isPlatform())
            ->mapWithKeys(fn (Role $role): array => [$role->value => $role->label()])
            ->all();
    }
}
