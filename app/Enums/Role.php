<?php

namespace App\Enums;

use App\Models\User;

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
     * Company roles the given user may assign to someone else.
     *
     * A role is assignable only when every permission it grants is already held
     * by the user, so nobody can hand out more access than they have. Platform
     * administrators may assign any company role.
     *
     * @return array<int, self>
     */
    public static function assignableBy(User $user): array
    {
        $companyRoles = array_values(array_filter(self::cases(), fn (self $role): bool => ! $role->isPlatform()));

        if ($user->isMaster()) {
            return $companyRoles;
        }

        $held = $user->getAllPermissions()->pluck('name')->all();

        return array_values(array_filter($companyRoles, fn (self $role): bool => array_diff(
            array_map(fn (Permission $permission): string => $permission->value, $role->permissions()),
            $held,
        ) === []));
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role): string => $role->value, self::cases());
    }
}
