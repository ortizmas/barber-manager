<?php

namespace App\Filament\Resources\Plans;

use App\Actions\Plans\SavePlan;
use App\Enums\PlanBillingInterval;
use App\Filament\Resources\Plans\Pages\CreatePlan;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Models\Plan;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static ?string $slug = 'planos';

    protected static ?string $modelLabel = 'plano SaaS';

    protected static ?string $pluralModelLabel = 'planos SaaS';

    protected static string|UnitEnum|null $navigationGroup = 'Plataforma';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plano')->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('name')->label('Nome')->required()->maxLength(CatalogEntryDetails::NAME_MAX_LENGTH),
                TextInput::make('code')->label('Código')->required()->maxLength(SavePlan::CODE_LENGTH)
                    ->disabledOn('edit')->helperText('Use letras, números e hífens. O código é definido no cadastro.'),
                Select::make('billing_interval')->label('Periodicidade')->options(PlanBillingInterval::class)->required(),
                TextInput::make('price')->label('Preço por período')->prefix(Plan::CURRENCY)->inputMode('decimal')->required(),
                Toggle::make('is_active')->label('Ativo')->default(true),
                Textarea::make('description')->label('Descrição')->maxLength(CatalogEntryDetails::DESCRIPTION_MAX_LENGTH)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nome')->searchable()->sortable(),
            TextColumn::make('code')->label('Código')->searchable(),
            TextColumn::make('billing_interval')->label('Periodicidade')->badge(),
            TextColumn::make('price')->label('Preço por período')->money(Plan::CURRENCY, locale: 'pt_BR')->sortable(),
            IconColumn::make('is_active')->label('Ativo')->boolean(),
        ])->filters([
            TernaryFilter::make('is_active')->label('Situação')->trueLabel('Ativos')->falseLabel('Inativos'),
        ])->recordActions([EditAction::make()])->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlans::route('/'),
            'create' => CreatePlan::route('/create'),
            'edit' => EditPlan::route('/{record}/edit'),
        ];
    }
}
