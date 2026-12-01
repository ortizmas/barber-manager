<?php

namespace App\Enums;

enum PlanLimit: string
{
    case Branches = 'max_branches';
    case Professionals = 'max_professionals';
    case Users = 'max_users';

    public function label(): string
    {
        return match ($this) {
            self::Branches => 'unidades',
            self::Professionals => 'profissionais',
            self::Users => 'usuários',
        };
    }
}
