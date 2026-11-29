<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InventoryOrderType: string implements HasLabel
{
    case Purchase = 'purchase';
    case Sale = 'sale';

    public function getLabel(): string
    {
        return match ($this) {
            self::Purchase => 'Compra',
            self::Sale => 'Venda',
        };
    }

    public function financialType(): FinancialCategoryType
    {
        return match ($this) {
            self::Purchase => FinancialCategoryType::Expense,
            self::Sale => FinancialCategoryType::Income,
        };
    }

    public function stockType(): StockMovementType
    {
        return match ($this) {
            self::Purchase => StockMovementType::Inbound,
            self::Sale => StockMovementType::Outbound,
        };
    }
}
