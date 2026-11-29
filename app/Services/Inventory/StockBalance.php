<?php

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use Illuminate\Database\Query\Builder;

class StockBalance
{
    public function available(int $branchId, int $productId): int
    {
        $total = $this->totals($branchId)->where('product_id', $productId)->first();

        return (int) ($total->stock_quantity ?? 0);
    }

    public function totals(int $branchId): Builder
    {
        return StockMovement::query()->where('branch_id', $branchId)->toBase()
            ->select('product_id')
            ->selectRaw('SUM(CASE WHEN type = ? THEN quantity ELSE -quantity END) AS stock_quantity', [
                StockMovementType::Inbound->value,
            ])
            ->groupBy('product_id');
    }
}
