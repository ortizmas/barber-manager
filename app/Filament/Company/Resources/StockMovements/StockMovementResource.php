<?php

namespace App\Filament\Company\Resources\StockMovements;

use App\Actions\StockMovements\RecordStockMovement;
use App\Enums\StockMovementType;
use App\Filament\Company\Resources\StockMovements\Pages\CreateStockMovement;
use App\Filament\Company\Resources\StockMovements\Pages\ListStockMovements;
use App\Models\StockMovement;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'movimentacoes-de-estoque';

    protected static ?string $modelLabel = 'movimentação de estoque';

    protected static ?string $pluralModelLabel = 'movimentações de estoque';

    protected static string|UnitEnum|null $navigationGroup = 'Estoque';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Movimentação')->columnSpanFull()->columns(2)->schema([
                Select::make('type')->label('Tipo')->options(StockMovementType::class)->required()->live(),
                Select::make('branch_id')->label('Unidade')
                    ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query) => $query->withoutTrashed()->where('is_active', true))
                    ->searchable()->required()->saveRelationshipsUsing(null),
                Select::make('product_id')->label('Produto')
                    ->relationship('product', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->searchable(['name', 'sku'])
                    ->getOptionLabelFromRecordUsing(fn ($record): string => $record->name.' ('.$record->sku.')')
                    ->required()->saveRelationshipsUsing(null),
                TextInput::make('quantity')->label('Quantidade')->integer()
                    ->minValue(1)->maxValue(RecordStockMovement::MAX_QUANTITY)->required(),
                DatePicker::make('occurred_on')->label('Data da movimentação')->required()
                    ->default(fn () => CarbonImmutable::now(app(TenantContext::class)->get()?->timezone)->toDateString()),
                Select::make('supplier_id')->label('Fornecedor')
                    ->relationship('supplier', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->searchable()->visible(fn (Get $get): bool => in_array($get('type'), [StockMovementType::Inbound, StockMovementType::Inbound->value], true))
                    ->saveRelationshipsUsing(null),
                TextInput::make('reason')->label('Motivo')->required()->maxLength(255)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('occurred_on')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('type')->label('Tipo')->badge()->sortable(),
                TextColumn::make('product.name')->label('Produto')->searchable()
                    ->description(fn (StockMovement $record): ?string => $record->product?->sku),
                TextColumn::make('quantity')->label('Quantidade')->sortable(),
                TextColumn::make('branch.name')->label('Unidade'),
                TextColumn::make('reason')->label('Motivo')->searchable()->wrap(),
                TextColumn::make('supplier.name')->label('Fornecedor')->toggleable(),
                TextColumn::make('creator.name')->label('Registrado por')->toggleable(),
                TextColumn::make('created_at')->label('Registrado em')
                    ->dateTime('d/m/Y H:i', fn () => app(TenantContext::class)->get()?->timezone)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(StockMovementType::class),
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
                SelectFilter::make('product_id')->label('Produto')->relationship('product', 'name')->searchable(),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('occurred_on')->orderByDesc('id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
            'create' => CreateStockMovement::route('/criar'),
        ];
    }
}
