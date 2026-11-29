<?php

namespace App\Filament\Resources\TenantUsers\Schemas;

use App\Enums\Role;
use App\Support\Tenancy\TenantScope;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Vínculo')
                    ->columns(2)
                    ->schema([
                        Select::make('tenant_id')
                            ->label('Empresa')
                            ->relationship('tenant', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live(),
                        Toggle::make('is_active')
                            ->label('Ativo')
                            ->default(true),
                    ]),

                Section::make('Dados do usuário')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->label('Senha')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->maxLength(255)
                            ->helperText('Deixe em branco para manter a senha atual.'),
                        Select::make('roles')
                            ->label('Perfis')
                            ->relationship(
                                'roles',
                                'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->whereIn('name', self::tenantRoleValues()),
                            )
                            ->multiple()
                            ->preload()
                            ->required()
                            ->helperText('Apenas perfis de empresa podem ser atribuídos aqui.'),
                    ]),

                Section::make('Unidades')
                    ->schema([
                        Select::make('branches')
                            ->label('Unidades vinculadas')
                            ->relationship(
                                'branches',
                                'name',
                                // The selected company scopes the options; the tenant
                                // global scope is removed because the master panel has
                                // no tenant context.
                                modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query
                                    ->withoutGlobalScope(TenantScope::class)
                                    ->where('tenant_id', $get('tenant_id')),
                            )
                            ->multiple()
                            ->preload()
                            ->helperText('Deixe em branco para conceder acesso a todas as unidades da empresa.'),
                    ]),
            ]);
    }

    /**
     * Values of every role that belongs to a tenant (i.e. everything but the
     * platform master role).
     *
     * @return array<int, string>
     */
    private static function tenantRoleValues(): array
    {
        return array_values(array_map(
            fn (Role $role): string => $role->value,
            array_filter(Role::cases(), fn (Role $role): bool => ! $role->isPlatform()),
        ));
    }
}
