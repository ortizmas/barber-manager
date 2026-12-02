<?php

namespace App\Filament\Shared;

use App\Filament\Company\Pages\AppointmentCalendar;
use App\Filament\Company\Pages\ManagementReports;
use App\Filament\Company\Pages\StockBalances;
use App\Filament\Company\Resources\CashSessions\CashSessionResource;
use App\Filament\Company\Resources\Customers\CustomerResource;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Plans\PlanResource;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Filament\Resources\Tenants\TenantResource;
use App\Filament\Resources\TenantUsers\UserResource;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

class QuickAccess extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -4;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.shared.quick-access';

    protected function getViewData(): array
    {
        $destinations = Filament::getCurrentPanel()?->getId() === 'admin' ? [
            [TenantResource::class, 'Empresas', Heroicon::OutlinedBuildingOffice2],
            [BranchResource::class, 'Unidades', Heroicon::OutlinedBuildingStorefront],
            [UserResource::class, 'Usuários por empresa', Heroicon::OutlinedUsers],
            [PlanResource::class, 'Planos SaaS', Heroicon::OutlinedRectangleStack],
            [SubscriptionResource::class, 'Assinaturas SaaS', Heroicon::OutlinedCreditCard],
        ] : [
            [AppointmentCalendar::class, 'Agenda', Heroicon::OutlinedCalendarDays],
            [CustomerResource::class, 'Clientes', Heroicon::OutlinedUsers],
            [CashSessionResource::class, 'Caixa', Heroicon::OutlinedBanknotes],
            [StockBalances::class, 'Saldo de estoque', Heroicon::OutlinedArchiveBox],
            [ManagementReports::class, 'Relatórios gerenciais', Heroicon::OutlinedChartBar],
        ];

        $links = [];
        foreach ($destinations as [$destination, $label, $icon]) {
            if ($destination::canAccess()) {
                $links[] = ['label' => $label, 'icon' => $icon, 'url' => $destination::getUrl()];
            }
        }

        return ['links' => $links];
    }
}
