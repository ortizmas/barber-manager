<?php

namespace App\Filament\Resources\PlatformUsers;

use App\Filament\Resources\PlatformUsers\Pages\CreateUser;
use App\Filament\Resources\PlatformUsers\Pages\EditUser;
use App\Filament\Resources\PlatformUsers\Pages\ListUsers;
use App\Filament\Resources\PlatformUsers\Schemas\UserForm;
use App\Filament\Resources\PlatformUsers\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Platform (master) users: administrators not bound to any tenant.
 *
 * This resource is intentionally scoped to `tenant_id IS NULL`. Tenant users
 * are managed by {@see \App\Filament\Resources\TenantUsers\UserResource}.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'platform-users';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Plataforma';

    protected static ?string $navigationLabel = 'Usuários da plataforma';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'usuário da plataforma';

    protected static ?string $pluralModelLabel = 'usuários da plataforma';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('tenant_id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
