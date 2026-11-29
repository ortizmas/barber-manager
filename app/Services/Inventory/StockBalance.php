<?php

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StockBalance
{
    public function lockForMovement(int $branchId, int $productId): void
    {
        $tenantId = app(TenantContext::class)->id();

        DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            "stock-movement:{$tenantId}:{$branchId}:{$productId}",
        ]);
    }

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
