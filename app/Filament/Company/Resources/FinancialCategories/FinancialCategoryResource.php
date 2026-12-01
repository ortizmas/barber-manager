<?php

namespace App\Filament\Company\Resources\FinancialCategories;

use App\Enums\FinancialCategoryType;
use App\Filament\Company\Resources\FinancialCategories\Pages\CreateFinancialCategory;
use App\Filament\Company\Resources\FinancialCategories\Pages\EditFinancialCategory;
use App\Filament\Company\Resources\FinancialCategories\Pages\ListFinancialCategories;
use App\Models\FinancialCategory;
use App\Support\CatalogEntryDetails;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class FinancialCategoryResource extends Resource
{
    protected static ?string $model = FinancialCategory::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'categorias-financeiras';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'categoria financeira';

    protected static ?string $pluralModelLabel = 'categorias financeiras';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cadastro')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(CatalogEntryDetails::NAME_MAX_LENGTH),
                    Select::make('type')->label('Tipo')->required()->options(FinancialCategoryType::class),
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
                TextColumn::make('type')->label('Tipo')->badge()->sortable(),
                TextColumn::make('description')->label('Descrição')->limit(80)->toggleable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(FinancialCategoryType::class),
                TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFinancialCategories::route('/'),
            'create' => CreateFinancialCategory::route('/criar'),
            'edit' => EditFinancialCategory::route('/{record}/editar'),
        ];
    }
}
