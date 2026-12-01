<?php

namespace App\Filament\Company\Resources\Products;

use App\Actions\Products\SaveProduct;
use App\Filament\Company\Resources\Products\Pages\CreateProduct;
use App\Filament\Company\Resources\Products\Pages\EditProduct;
use App\Filament\Company\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Support\CatalogEntryDetails;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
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
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'produtos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Estoque';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'produto';

    protected static ?string $pluralModelLabel = 'produtos';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cadastro')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(CatalogEntryDetails::NAME_MAX_LENGTH),
                    TextInput::make('sku')->label('SKU')->required()->maxLength(SaveProduct::SKU_MAX_LENGTH)
                        ->helperText('Use letras, números, pontos, hífens ou sublinhados.'),
                    TextInput::make('price')->label('Preço de venda')->inputMode('decimal')->required()
                        ->prefix(fn (): string => app(TenantContext::class)->get()?->currency ?? 'BRL'),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                    Textarea::make('description')->label('Descrição')->maxLength(CatalogEntryDetails::DESCRIPTION_MAX_LENGTH)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('sku')->label('SKU')->searchable()->sortable(),
                TextColumn::make('price')->label('Preço de venda')->sortable()->money(
                    currency: fn (): string => app(TenantContext::class)->get()?->currency ?? 'BRL',
                    locale: 'pt_BR',
                    decimalPlaces: 2,
                ),
                TextColumn::make('description')->label('Descrição')->limit(80)->toggleable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos')])
            ->recordActions([EditAction::make()])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/criar'),
            'edit' => EditProduct::route('/{record}/editar'),
        ];
    }
}
