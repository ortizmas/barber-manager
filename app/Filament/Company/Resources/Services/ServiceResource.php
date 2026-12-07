<?php

namespace App\Filament\Company\Resources\Services;

use App\Actions\Services\SaveService;
use App\Filament\Company\Resources\Services\Pages\CreateService;
use App\Filament\Company\Resources\Services\Pages\EditService;
use App\Filament\Company\Resources\Services\Pages\ListServices;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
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

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'servicos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScissors;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'serviço';

    protected static ?string $pluralModelLabel = 'serviços';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cadastro')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(SaveService::NAME_MAX_LENGTH),
                    Select::make('service_category_id')->label('Categoria')
                        ->relationship('category', 'name')->searchable()->required()
                        ->saveRelationshipsUsing(null),
                    TextInput::make('price')->label('Preço')->inputMode('decimal')->required()
                        ->prefix(fn (): string => app(TenantContext::class)->get()?->currency ?? 'BRL'),
                    TextInput::make('duration_minutes')->label('Duração')->suffix('min')
                        ->integer()->minValue(1)->maxValue(SaveService::DURATION_MAX_MINUTES)->required(),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                    Textarea::make('description')->label('Descrição')->maxLength(SaveService::DESCRIPTION_MAX_LENGTH)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->searchPlaceholder('Nome do serviço')
            ->columns([
                TextColumn::make('name')->label('Nome')->weight('semibold')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Categoria'),
                TextColumn::make('price')->label('Preço')->sortable()->money(
                    currency: fn (): string => app(TenantContext::class)->get()?->currency ?? 'BRL',
                    locale: 'pt_BR',
                    decimalPlaces: 2,
                ),
                TextColumn::make('duration_minutes')->label('Duração')->suffix(' min')->sortable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('service_category_id')->label('Categoria')->relationship('category', 'name')->searchable(),
                TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/criar'),
            'edit' => EditService::route('/{record}/editar'),
        ];
    }
}
