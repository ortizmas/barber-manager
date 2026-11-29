<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FinancialCategoryType: string implements HasLabel
{
    case Income = 'income';
    case Expense = 'expense';

    public function getLabel(): string
    {
        return match ($this) {
            self::Income => 'Receita',
            self::Expense => 'Despesa',
        };
    }
}
