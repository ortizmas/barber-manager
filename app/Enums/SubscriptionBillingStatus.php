<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionBillingStatus: string implements HasColor, HasLabel
{
    case Unmanaged = 'unmanaged';
    case Pending = 'pending';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case NoCurrentTerm = 'no_current_term';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unmanaged => 'Controle desativado',
            self::Pending => 'Aguardando pagamento',
            self::Paid => 'Quitada',
            self::Overdue => 'Em atraso',
            self::NoCurrentTerm => 'Sem vigência',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unmanaged => 'gray',
            self::Pending => 'warning',
            self::Paid => 'success',
            self::Overdue, self::NoCurrentTerm => 'danger',
        };
    }

    public function blocksAccess(): bool
    {
        return $this === self::Overdue || $this === self::NoCurrentTerm;
    }
}
