<?php

namespace App\Filament\Company\Resources\InventoryOrders;

use App\Actions\InventoryOrders\RecordInventoryOrder;
use App\Actions\StockMovements\RecordStockMovement;
use App\Enums\InventoryOrderType;
use App\Enums\PlanFeature;
use App\Filament\Company\Resources\InventoryOrders\Pages\CreateInventoryOrder;
use App\Filament\Company\Resources\InventoryOrders\Pages\ListInventoryOrders;
use App\Filament\Company\Resources\InventoryOrders\Pages\ViewInventoryOrder;
use App\Models\Coupon;
use App\Models\FinancialCategory;
use App\Models\InventoryOrder;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Services\Subscriptions\PlanAccess;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class InventoryOrderResource extends Resource
{
    protected static ?string $model = InventoryOrder::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'compras-e-vendas';

    protected static ?string $modelLabel = 'operação';

    protected static ?string $pluralModelLabel = 'compras e vendas';

    protected static string|UnitEnum|null $navigationGroup = 'Estoque';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Operação')->columnSpanFull()->columns(2)->schema([
                Select::make('type')->label('Tipo')->options(InventoryOrderType::class)->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('financial_category_id', null)),
                Select::make('branch_id')->label('Unidade')->searchable()->required()
                    ->relationship('branch', 'name', modifyQueryUsing: fn (Builder $query) => $query->withoutTrashed()->where('is_active', true))
                    ->saveRelationshipsUsing(null),
                Select::make('supplier_id')->label('Fornecedor')->searchable()->required()
                    ->visible(fn (Get $get): bool => self::orderType($get('type')) === InventoryOrderType::Purchase)
                    ->relationship('supplier', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->saveRelationshipsUsing(null),
                Select::make('customer_id')->label('Cliente')->searchable()
                    ->visible(fn (Get $get): bool => self::orderType($get('type')) === InventoryOrderType::Sale)
                    ->relationship('customer', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                    ->saveRelationshipsUsing(null),
                self::searchableSelect('financial_category_id', 'Categoria financeira', fn (Get $get): Builder => FinancialCategory::query()
                    ->where('is_active', true)->where('type', self::orderType($get('type'))?->financialType()->value)),
                self::searchableSelect('payment_method_id', 'Método de pagamento', fn (): Builder => PaymentMethod::query()->where('is_active', true)),
                TextInput::make('coupon_code')->label('Cupom')->maxLength(Coupon::CODE_LENGTH)
                    ->visible(fn (Get $get): bool => self::orderType($get('type')) === InventoryOrderType::Sale
                        && app(PlanAccess::class)->allows(PlanFeature::Loyalty)),
            ]),
            Repeater::make('items')->label('Itens')->columnSpanFull()->columns(3)->minItems(1)
                ->maxItems(RecordInventoryOrder::MAX_ITEMS)->addActionLabel('Adicionar produto')->reorderable(false)
                ->mutateDehydratedStateUsing(fn (?array $state): array => $state ?? [])
                ->schema([
                    Select::make('product_id')->label('Produto')->searchable()->required()->live()
                        ->options(fn (Select $component): array => $component->getSearchResults(''))
                        ->getSearchResultsUsing(fn (string $search): array => Product::query()->where('is_active', true)
                            ->where(fn (Builder $query) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('sku', '%'.$search.'%'))
                            ->orderBy('name')->limit(30)->get(['id', 'name', 'sku'])
                            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->name.' ('.$product->sku.')'])->all())
                        ->getOptionLabelUsing(function ($value): ?string {
                            $product = filter_var($value, FILTER_VALIDATE_INT) !== false
                                ? Product::query()->where('is_active', true)->find($value, ['name', 'sku']) : null;

                            return $product === null ? null : $product->name.' ('.$product->sku.')';
                        }),
                    TextInput::make('quantity')->label('Quantidade')->integer()->minValue(1)
                        ->maxValue(RecordStockMovement::MAX_QUANTITY)->default(1)->required(),
                    TextInput::make('unit_price')->label('Custo unitário')->inputMode('decimal')->required()
                        ->prefix(fn (): ?string => app(TenantContext::class)->get()?->currency)
                        ->visible(fn (Get $get): bool => self::orderType($get('../../type')) === InventoryOrderType::Purchase),
                    TextEntry::make('catalog_price')->label('Preço de venda')
                        ->visible(fn (Get $get): bool => self::orderType($get('../../type')) === InventoryOrderType::Sale)
                        ->state(fn (Get $get): ?string => filter_var($get('product_id'), FILTER_VALIDATE_INT) !== false
                            ? Product::query()->where('is_active', true)->whereKey($get('product_id'))->value('price') : null)
                        ->money(fn (): ?string => app(TenantContext::class)->get()?->currency, locale: 'pt_BR'),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Operação')->columnSpanFull()->columns(3)->schema([
                TextEntry::make('type')->label('Tipo')->badge(),
                TextEntry::make('occurred_on')->label('Data')->date('d/m/Y'),
                TextEntry::make('branch.name')->label('Unidade'),
                TextEntry::make('supplier.name')->label('Fornecedor')
                    ->visible(fn (InventoryOrder $record): bool => $record->type === InventoryOrderType::Purchase),
                TextEntry::make('customer.name')->label('Cliente')->placeholder('—')
                    ->visible(fn (InventoryOrder $record): bool => $record->type === InventoryOrderType::Sale),
                TextEntry::make('financialEntry.paymentMethod.name')->label('Pagamento'),
                TextEntry::make('financialEntry.category.name')->label('Categoria financeira'),
                TextEntry::make('financialEntry.couponRedemption.code')->label('Cupom')
                    ->visible(fn (InventoryOrder $record): bool => $record->financialEntry?->couponRedemption !== null),
                TextEntry::make('financialEntry.couponRedemption.gross_amount')->label('Valor original')
                    ->money(fn (InventoryOrder $record): string => $record->currency, locale: 'pt_BR')
                    ->visible(fn (InventoryOrder $record): bool => $record->financialEntry?->couponRedemption !== null),
                TextEntry::make('financialEntry.couponRedemption.discount_amount')->label('Desconto')
                    ->money(fn (InventoryOrder $record): string => $record->currency, locale: 'pt_BR')
                    ->visible(fn (InventoryOrder $record): bool => $record->financialEntry?->couponRedemption !== null),
                TextEntry::make('total')->label('Total')
                    ->money(fn (InventoryOrder $record): string => $record->currency, locale: 'pt_BR'),
            ]),
            RepeatableEntry::make('items')->label('Itens')->columnSpanFull()->columns(4)->schema([
                TextEntry::make('product.name')->label('Produto'),
                TextEntry::make('product.sku')->label('SKU'),
                TextEntry::make('quantity')->label('Quantidade'),
                TextEntry::make('unit_price')->label('Valor unitário')->numeric(decimalPlaces: 2, locale: 'pt_BR'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('Número')->sortable(),
                TextColumn::make('occurred_on')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('type')->label('Tipo')->badge(),
                TextColumn::make('branch.name')->label('Unidade'),
                TextColumn::make('supplier.name')->label('Fornecedor')->searchable()->placeholder('—'),
                TextColumn::make('customer.name')->label('Cliente')->searchable()->placeholder('—'),
                TextColumn::make('total')->label('Total')
                    ->money(fn (InventoryOrder $record): string => $record->currency, locale: 'pt_BR'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(InventoryOrderType::class),
                SelectFilter::make('branch_id')->label('Unidade')->relationship('branch', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('occurred_on')->orderByDesc('id'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryOrders::route('/'),
            'create' => CreateInventoryOrder::route('/criar'),
            'view' => ViewInventoryOrder::route('/{record}'),
        ];
    }

    private static function searchableSelect(string $field, string $label, Closure $options): Select
    {
        return Select::make($field)->label($label)->required()->searchable()
            ->options(fn (Get $get): array => $options($get)->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getSearchResultsUsing(fn (Get $get, string $search): array => $options($get)
                ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getOptionLabelUsing(fn (Get $get, $value): ?string => filter_var($value, FILTER_VALIDATE_INT) !== false
                ? $options($get)->whereKey($value)->value('name') : null);
    }

    private static function orderType(mixed $value): ?InventoryOrderType
    {
        return match (true) {
            $value instanceof InventoryOrderType => $value,
            is_string($value) => InventoryOrderType::tryFrom($value),
            default => null,
        };
    }
}
