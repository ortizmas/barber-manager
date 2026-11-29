<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum Permission: string
{
    // Platform (master) — not scoped to a single tenant.
    case TenantsManage = 'tenants.manage';
    case PlansManage = 'plans.manage';
    case SubscriptionsManage = 'subscriptions.manage';
    case PlatformReports = 'platform.reports';

    // Tenant — operational permissions.
    case BranchesView = 'branches.view';
    case BranchesManage = 'branches.manage';
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case ProfessionalsView = 'professionals.view';
    case ProfessionalsManage = 'professionals.manage';
    case ServicesView = 'services.view';
    case ServicesManage = 'services.manage';
    case AppointmentsView = 'appointments.view';
    case AppointmentsManage = 'appointments.manage';
    case SchedulesView = 'schedules.view';
    case SchedulesManage = 'schedules.manage';
    case FinancialView = 'financial.view';
    case FinancialManage = 'financial.manage';
    case CashierView = 'cashier.view';
    case CashierManage = 'cashier.manage';
    case CommissionsView = 'commissions.view';
    case CommissionsManage = 'commissions.manage';
    case ProductsView = 'products.view';
    case ProductsManage = 'products.manage';
    case SuppliersManage = 'suppliers.manage';
    case StockView = 'stock.view';
    case StockManage = 'stock.manage';
    case LoyaltyManage = 'loyalty.manage';
    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';
    case SettingsManage = 'settings.manage';

    /**
     * Module/group the permission belongs to (the prefix before the dot).
     */
    public function group(): string
    {
        return Str::before($this->value, '.');
    }

    public function label(): string
    {
        return match ($this) {
            self::TenantsManage => 'Gerenciar empresas',
            self::PlansManage => 'Gerenciar planos',
            self::SubscriptionsManage => 'Gerenciar assinaturas',
            self::PlatformReports => 'Relatórios da plataforma',
            self::BranchesView => 'Ver unidades',
            self::BranchesManage => 'Gerenciar unidades',
            self::UsersView => 'Ver usuários',
            self::UsersManage => 'Gerenciar usuários',
            self::CustomersView => 'Ver clientes',
            self::CustomersManage => 'Gerenciar clientes',
            self::ProfessionalsView => 'Ver profissionais',
            self::ProfessionalsManage => 'Gerenciar profissionais',
            self::ServicesView => 'Ver serviços',
            self::ServicesManage => 'Gerenciar serviços',
            self::AppointmentsView => 'Ver agendamentos',
            self::AppointmentsManage => 'Gerenciar agendamentos',
            self::SchedulesView => 'Ver horários',
            self::SchedulesManage => 'Gerenciar horários e bloqueios',
            self::FinancialView => 'Ver financeiro',
            self::FinancialManage => 'Gerenciar financeiro',
            self::CashierView => 'Ver caixa',
            self::CashierManage => 'Operar caixa',
            self::CommissionsView => 'Ver comissões',
            self::CommissionsManage => 'Gerenciar comissões',
            self::ProductsView => 'Ver produtos',
            self::ProductsManage => 'Gerenciar produtos',
            self::SuppliersManage => 'Gerenciar fornecedores',
            self::StockView => 'Ver estoque',
            self::StockManage => 'Gerenciar estoque',
            self::LoyaltyManage => 'Gerenciar fidelidade',
            self::ReportsView => 'Ver relatórios',
            self::ReportsExport => 'Exportar relatórios',
            self::SettingsManage => 'Gerenciar configurações',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }

    /**
     * Permissions that belong to the platform (master) scope.
     *
     * @return array<int, self>
     */
    public static function platform(): array
    {
        return [
            self::TenantsManage,
            self::PlansManage,
            self::SubscriptionsManage,
            self::PlatformReports,
        ];
    }

    /**
     * Permissions that belong to a tenant scope.
     *
     * @return array<int, self>
     */
    public static function tenant(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $permission): bool => ! in_array($permission, self::platform(), true),
        ));
    }
}
