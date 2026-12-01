<?php

namespace App\Filament\Company\Resources\Suppliers;

use App\Actions\Suppliers\SaveSupplier;
use App\Filament\Company\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Company\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Company\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\Supplier;
use App\Support\ContactDetails;
use App\Support\Documents\Cnpj;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'fornecedores';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Estoque';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'fornecedor';

    protected static ?string $pluralModelLabel = 'fornecedores';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cadastro')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(ContactDetails::NAME_MAX_LENGTH),
                    TextInput::make('cnpj')->label('CNPJ')->maxLength(SaveSupplier::CNPJ_MAX_LENGTH),
                    TextInput::make('phone')->label('Telefone')->inputMode('tel')->maxLength(ContactDetails::PHONE_MAX_LENGTH),
                    TextInput::make('email')->label('E-mail')->email()->maxLength(ContactDetails::EMAIL_MAX_LENGTH),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('cnpj')->label('CNPJ')
                    ->formatStateUsing(fn (string $state): ?string => Cnpj::format($state, allowAlphanumeric: true))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereLike('cnpj', '%'.str_replace(['.', '/', '-'], '', $search).'%')),
                TextColumn::make('phone')->label('Telefone')->searchable(),
                TextColumn::make('email')->label('E-mail')->searchable()->toggleable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos')])
            ->recordActions([EditAction::make()])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuppliers::route('/'),
            'create' => CreateSupplier::route('/criar'),
            'edit' => EditSupplier::route('/{record}/editar'),
        ];
    }
}
