<?php

namespace App\Filament\Company\Pages;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Inventory\StockBalance;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class StockBalances extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'saldo-de-estoque';

    protected static ?string $title = 'Saldo de estoque';

    protected static string|UnitEnum|null $navigationGroup = 'Estoque';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected string $view = 'filament.company.pages.stock-balances';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', StockMovement::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->balanceQuery())
            ->columns([
                TextColumn::make('name')->label('Produto')->searchable()->sortable(),
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('stock_quantity')->label('Saldo')->sortable()
                    ->badge()->color(fn ($state): string => (int) $state < 0 ? 'danger' : 'gray'),
                IconColumn::make('is_active')->label('Produto ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch')->label('Unidade')->searchable()->selectablePlaceholder(false)
                    ->options(fn () => Branch::withTrashed()->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn () => Branch::query()->where('is_active', true)->orderBy('name')->orderBy('id')->value('id')
                        ?? Branch::withTrashed()->orderBy('name')->orderBy('id')->value('id'))
                    ->query(fn (Builder $query): Builder => $query),
            ])
            ->deferFilters(false)
            ->defaultSort('name')
            ->emptyStateHeading('Nenhum produto para exibir')
            ->emptyStateDescription('Selecione uma unidade da empresa para consultar o saldo.');
    }

    private function balanceQuery(): Builder
    {
        $branchId = filter_var($this->getTableFilterState('branch')['value'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $query = Product::query()->select('products.*');

        if ($branchId === false) {
            return $query->selectRaw('0 AS stock_quantity')->whereRaw('1 = 0');
        }

        return $query
            ->whereExists(Branch::withTrashed()->whereKey($branchId)->toBase()->selectRaw('1'))
            ->leftJoinSub(app(StockBalance::class)->totals($branchId), 'balances', 'balances.product_id', '=', 'products.id')
            ->selectRaw('COALESCE(balances.stock_quantity, 0) AS stock_quantity');
    }
}
