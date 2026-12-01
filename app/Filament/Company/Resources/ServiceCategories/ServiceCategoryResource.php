<?php

namespace App\Filament\Company\Resources\ServiceCategories;

use App\Actions\ServiceCategories\SaveServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\Pages\CreateServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\Pages\EditServiceCategory;
use App\Filament\Company\Resources\ServiceCategories\Pages\ListServiceCategories;
use App\Models\ServiceCategory;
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

class ServiceCategoryResource extends Resource
{
    protected static ?string $model = ServiceCategory::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'categorias-de-servicos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'categoria de serviço';

    protected static ?string $pluralModelLabel = 'categorias de serviços';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cadastro')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(SaveServiceCategory::NAME_MAX_LENGTH),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                    Textarea::make('description')->label('Descrição')->maxLength(SaveServiceCategory::DESCRIPTION_MAX_LENGTH)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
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
            'index' => ListServiceCategories::route('/'),
            'create' => CreateServiceCategory::route('/criar'),
            'edit' => EditServiceCategory::route('/{record}/editar'),
        ];
    }
}
