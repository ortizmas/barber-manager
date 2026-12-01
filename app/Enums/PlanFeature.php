<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PlanFeature: string implements HasLabel
{
    case PublicBooking = 'public_booking';
    case FinancialReports = 'financial_reports';
    case Inventory = 'inventory';
    case Loyalty = 'loyalty';

    public function getLabel(): string
    {
        return match ($this) {
            self::PublicBooking => 'Portal público de agendamento',
            self::FinancialReports => 'Relatórios financeiros',
            self::Inventory => 'Estoque, compras e vendas',
            self::Loyalty => 'Fidelidade, cupons e clube',
        };
    }
}
