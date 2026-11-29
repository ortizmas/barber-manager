<?php

namespace App\Filament\Resources\TenantUsers;

use App\Filament\Resources\TenantUsers\Pages\CreateUser;
use App\Filament\Resources\TenantUsers\Pages\EditUser;
use App\Filament\Resources\TenantUsers\Pages\ListUsers;
use App\Filament\Resources\TenantUsers\Schemas\UserForm;
use App\Filament\Resources\TenantUsers\Tables\UsersTable;
use App\Models\User;
use App\Support\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tenant users: users bound to a company (`tenant_id` is not null).
 *
 * Platform (master) users are managed by
 * {@see \App\Filament\Resources\PlatformUsers\UserResource}.
 *
 * The master panel runs without a tenant context, so counting the branches of
 * each user requires opting out of the tenant global scope.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'tenant-users';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Plataforma';

    protected static ?string $navigationLabel = 'Usuários por empresa';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'usuário';

    protected static ?string $pluralModelLabel = 'usuários por empresa';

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
        return parent::getEloquentQuery()
            ->whereNotNull('tenant_id')
            ->withCount([
                'branches' => fn (Builder $query): Builder => $query->withoutGlobalScope(TenantScope::class),
            ]);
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
