<?php

namespace App\Filament\Widgets;

use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantScope;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Platform-wide metrics for the master dashboard.
 *
 * The panel runs without a tenant context, so tenant-owned models (branches)
 * are queried with the tenant global scope removed.
 */
class MasterStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -10;

    protected ?string $heading = 'Visão geral da plataforma';

    protected function getStats(): array
    {
        $tenants = Tenant::query()->count();
        $activeTenants = Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->count();

        $branches = Branch::query()
            ->withoutGlobalScope(TenantScope::class)
            ->count();

        $platformUsers = User::query()
            ->whereNull('tenant_id')
            ->count();

        $tenantUsers = User::query()
            ->whereNotNull('tenant_id')
            ->count();

        return [
            Stat::make('Empresas', $tenants)
                ->description($activeTenants.' ativa(s)')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('primary')
                ->icon(Heroicon::OutlinedBuildingOffice2),
            Stat::make('Unidades', $branches)
                ->color('success')
                ->icon(Heroicon::OutlinedBuildingStorefront),
            Stat::make('Usuários da plataforma', $platformUsers)
                ->color('info')
                ->icon(Heroicon::OutlinedShieldCheck),
            Stat::make('Usuários de empresas', $tenantUsers)
                ->color('warning')
                ->icon(Heroicon::OutlinedUsers),
        ];
    }
}
