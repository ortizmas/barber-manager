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
        $tenants = Tenant::query()->toBase()->selectRaw(
            'COUNT(*) AS total, COUNT(*) FILTER (WHERE status = ?) AS active',
            [TenantStatus::Active->value],
        )->first();

        $branches = Branch::query()
            ->withoutGlobalScope(TenantScope::class)
            ->count();

        $users = User::query()->toBase()->selectRaw(
            'COUNT(*) FILTER (WHERE tenant_id IS NULL) AS platform, COUNT(*) FILTER (WHERE tenant_id IS NOT NULL) AS company',
        )->first();

        return [
            Stat::make('Empresas', $tenants->total)
                ->description($tenants->active.' ativa(s)')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->color('primary')
                ->icon(Heroicon::OutlinedBuildingOffice2),
            Stat::make('Unidades', $branches)
                ->color('success')
                ->icon(Heroicon::OutlinedBuildingStorefront),
            Stat::make('Usuários da plataforma', $users->platform)
                ->color('info')
                ->icon(Heroicon::OutlinedShieldCheck),
            Stat::make('Usuários de empresas', $users->company)
                ->color('warning')
                ->icon(Heroicon::OutlinedUsers),
        ];
    }
}
