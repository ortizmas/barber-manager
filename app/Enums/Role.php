<?php

namespace App\Enums;

enum Role: string
{
    case Master = 'master';
    case Owner = 'owner';
    case Manager = 'manager';
    case Receptionist = 'receptionist';
    case Barber = 'barber';

    public function label(): string
    {
        return match ($this) {
            self::Master => 'Administrador Master',
            self::Owner => 'Proprietário',
            self::Manager => 'Gerente',
            self::Receptionist => 'Recepcionista',
            self::Barber => 'Barbeiro',
        };
    }

    public function isPlatform(): bool
    {
        return $this === self::Master;
    }

    /**
     * Permissions granted to this role.
     *
     * @return array<int, Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Master => Permission::platform(),
            self::Owner => Permission::tenant(),
            self::Manager => array_values(array_filter(
                Permission::tenant(),
                fn (Permission $permission): bool => $permission !== Permission::SettingsManage,
            )),
            self::Receptionist => [
                Permission::BranchesView,
                Permission::CustomersView,
                Permission::CustomersManage,
                Permission::ProfessionalsView,
                Permission::ServicesView,
                Permission::ProductsView,
                Permission::AppointmentsView,
                Permission::AppointmentsManage,
                Permission::SchedulesView,
                Permission::CashierView,
                Permission::CashierManage,
            ],
            self::Barber => [
                Permission::CustomersView,
                Permission::AppointmentsView,
                Permission::SchedulesView,
                Permission::CommissionsView,
            ],
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role): string => $role->value, self::cases());
    }
}
