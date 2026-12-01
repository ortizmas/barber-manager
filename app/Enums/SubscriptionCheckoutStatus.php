<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriptionCheckoutStatus: string implements HasColor, HasLabel
{
    case Creating = 'creating';
    case Open = 'open';
    case Processing = 'processing';
    case Paid = 'paid';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::Creating => 'Aguardando link',
            self::Open => 'Aguardando pagamento',
            self::Processing => 'Em processamento',
            self::Paid => 'Pago',
            self::Expired => 'Expirado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Creating, self::Processing => 'info',
            self::Open => 'warning',
            self::Paid => 'success',
            self::Expired => 'gray',
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Paid || $this === self::Expired;
    }
}
