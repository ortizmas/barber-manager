<?php

namespace App\Providers\Filament;

use App\Filament\Company\Livewire\AppointmentNotifications;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Filament\Company\Pages\FinancialReports;
use App\Filament\Company\Pages\LoyaltyLedger;
use App\Filament\Company\Pages\LoyaltySettings;
use App\Filament\Company\Pages\ManagementReports;
use App\Filament\Company\Pages\StockBalances;
use App\Filament\Company\Resources\CashSessions\CashSessionResource;
use App\Filament\Company\Resources\ClubCycles\ClubCycleResource;
use App\Filament\Company\Resources\ClubPlans\ClubPlanResource;
use App\Filament\Company\Resources\Commissions\CommissionResource;
use App\Filament\Company\Resources\Coupons\CouponResource;
use App\Filament\Company\Resources\Customers\CustomerResource;
use App\Filament\Company\Resources\FinancialCategories\FinancialCategoryResource;
use App\Filament\Company\Resources\FinancialEntries\FinancialEntryResource;
use App\Filament\Company\Resources\FinancialObligations\FinancialObligationResource;
use App\Filament\Company\Resources\InventoryOrders\InventoryOrderResource;
use App\Filament\Company\Resources\PaymentMethods\PaymentMethodResource;
use App\Filament\Company\Resources\Products\ProductResource;
use App\Filament\Company\Resources\Professionals\ProfessionalResource;
use App\Filament\Company\Resources\ScheduleBlocks\ScheduleBlockResource;
use App\Filament\Company\Resources\ServiceCategories\ServiceCategoryResource;
use App\Filament\Company\Resources\Services\ServiceResource;
use App\Filament\Company\Resources\StockMovements\StockMovementResource;
use App\Filament\Company\Resources\Suppliers\SupplierResource;
use App\Filament\Company\Resources\Users\UserResource;
use App\Filament\Company\Resources\WorkSchedules\WorkScheduleResource;
use App\Filament\Company\Widgets\OperationalStats;
use App\Filament\Company\Widgets\TrialNotice;
use App\Filament\Company\Widgets\UpcomingAppointments;
use App\Filament\Pages\CompanySettings;
use App\Filament\Shared\Dashboard;
use App\Filament\Shared\QuickAccess;
use App\Http\Middleware\EnsureCompanySupportSession;
use App\Http\Middleware\EnsureTenantContext;
use App\Models\Tenant;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Company (barbearia) panel, served under `/painel/{tenant:slug}`.
 *
 * Native Filament tenancy is used here only to build the tenant aware routes
 * and URLs. Data isolation is never delegated to Filament: it is enforced by
 * the project's own tenancy layer (TenantContext / TenantScope) which the
 * EnsureTenantContext middleware activates inside the tenant middleware stack.
 */
class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('app')
            ->path('painel')
            ->databaseNotifications(livewireComponent: AppointmentNotifications::class, isLazy: false)
            ->databaseNotificationsPollingInterval(null)
            ->login()
            ->passwordReset()
            ->brandName(config('app.name'))
            ->font('Instrument Sans')
            ->colors([
                'primary' => config('brand.primary'),
            ])
            ->viteTheme('resources/css/filament/theme.css')
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('17.5rem')
            ->sidebarCollapsibleOnDesktop()
            ->tenant(Tenant::class, 'slug')
            ->tenantProfile(CompanySettings::class)
            ->navigationGroups([
                NavigationGroup::make('Agendamentos')->icon(Heroicon::OutlinedCalendarDays)->collapsible(),
                NavigationGroup::make('Cadastros')->icon(Heroicon::OutlinedRectangleStack)->collapsed(),
                NavigationGroup::make('Financeiro')->icon(Heroicon::OutlinedBanknotes)->collapsed(),
                NavigationGroup::make('Estoque')->icon(Heroicon::OutlinedArchiveBox)->collapsed(),
                NavigationGroup::make('Fidelidade')->icon(Heroicon::OutlinedGift)->collapsed(),
                NavigationGroup::make('Relatórios')->icon(Heroicon::OutlinedChartBar)->collapsed(),
                NavigationGroup::make('Empresa')->icon(Heroicon::OutlinedCog6Tooth)->collapsible(),
            ])
            ->navigationItems([
                NavigationItem::make('Configurações da empresa')->group('Empresa')
                    ->visible(fn (): bool => ($tenant = Filament::getTenant()) !== null && CompanySettings::canView($tenant))
                    ->url(fn (): ?string => Filament::getTenantProfileUrl())
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.app.tenant.profile')),
                NavigationItem::make('Portal de agendamento')->group('Empresa')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->visible(fn (): bool => ($tenant = Filament::getTenant()) !== null && Gate::allows('bookPublicly', $tenant))
                    ->url(fn (): string => route('public-booking.show', ['tenant' => Filament::getTenant()]))
                    ->openUrlInNewTab(),
            ])
            ->pages([
                Dashboard::class,
                AppointmentCalendar::class,
                ManagementReports::class,
                FinancialReports::class,
                StockBalances::class,
                LoyaltySettings::class,
                LoyaltyLedger::class,
            ])
            ->resources([CustomerResource::class, ProfessionalResource::class, ServiceCategoryResource::class, ServiceResource::class, WorkScheduleResource::class, ScheduleBlockResource::class, FinancialCategoryResource::class, PaymentMethodResource::class, FinancialEntryResource::class, FinancialObligationResource::class, CashSessionResource::class, CommissionResource::class, ProductResource::class, SupplierResource::class, StockMovementResource::class, InventoryOrderResource::class, CouponResource::class, ClubPlanResource::class, ClubCycleResource::class, UserResource::class])
            ->widgets([
                TrialNotice::class,
                OperationalStats::class,
                UpcomingAppointments::class,
                QuickAccess::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                EnsureCompanySupportSession::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->tenantMiddleware([
                EnsureTenantContext::class,
            ], isPersistent: true);
    }
}
