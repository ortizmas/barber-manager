<?php

namespace App\Http\Middleware;

use App\Enums\PlanFeature;
use App\Services\Subscriptions\PlanAccess;
use App\Services\Subscriptions\SubscriptionBilling;
use App\Services\Subscriptions\TenantTrial;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolver;
use Closure;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves and activates the tenant context for the current request.
 *
 * Each pipeline resolves its own tenant. Nested pipelines, such as
 * Livewire persistent middleware, restore the context of the outer pipeline.
 *
 * Guards:
 *  - inactive tenants are blocked;
 *  - inactive users are blocked;
 *  - a tenant user can never act on another tenant (prevents IDOR).
 */
class EnsureTenantContext
{
    public function __construct(private readonly TenantResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);
        $previous = $context->get();
        $context->forget();

        try {
            $user = $request->user();

            if ($user !== null && ! $user->is_active) {
                abort(403, 'Sua conta está inativa.');
            }

            $tenant = $this->resolver->resolve($request);

            if ($tenant !== null) {
                abort_unless($tenant->isActive(), 403, 'Esta empresa está indisponível.');

                if ($user !== null && ! $user->isMaster() && $user->tenant_id !== $tenant->id) {
                    abort(403, 'Você não tem acesso a esta empresa.');
                }

                if (! $user?->isMaster()) {
                    abort_unless(app(TenantTrial::class)->allowsAccess($tenant), 403,
                        'O período de teste terminou. Entre em contato com a administração para ativar uma assinatura.');
                    abort_unless(app(SubscriptionBilling::class)->allowsAccess($tenant), 403,
                        'A assinatura requer regularização. Entre em contato com a administração para recuperar o acesso.');
                }

                $context->set($tenant);

                if ($request->isMethod('GET') && ! $request->expectsJson() && $user?->canAccessTenant($tenant)
                    && $request->route('record') === null
                    && ($feature = $this->requestedFeature($request)) !== null
                    && ! app(PlanAccess::class)->allows($feature, $tenant)) {
                    return response()->view('errors.feature-unavailable', [
                        'icon' => Heroicon::OutlinedLockClosed,
                        'title' => 'Módulo não incluído no plano',
                        'description' => 'O módulo “'.$feature->getLabel().'” está bloqueado no plano da empresa. Fale com o responsável pela assinatura para verificar as opções de acesso.',
                        'backUrl' => route('filament.app.pages.dashboard', ['tenant' => $tenant]),
                    ], 403, ['Cache-Control' => 'no-store, private']);
                }
            }

            return $next($request);
        } finally {
            $context->set($previous);
        }
    }

    private function requestedFeature(Request $request): ?PlanFeature
    {
        return match (true) {
            $request->routeIs('filament.app.pages.relatorios-financeiros') => PlanFeature::FinancialReports,
            $request->routeIs(
                'filament.app.resources.produtos.*',
                'filament.app.resources.fornecedores.*',
                'filament.app.resources.movimentacoes-de-estoque.*',
                'filament.app.resources.compras-e-vendas.*',
                'filament.app.pages.saldo-de-estoque',
            ) => PlanFeature::Inventory,
            $request->routeIs(
                'filament.app.resources.cupons.*',
                'filament.app.resources.planos-do-clube.*',
                'filament.app.resources.assinantes-do-clube.*',
                'filament.app.pages.programa-de-fidelidade',
                'filament.app.pages.extrato-de-pontos',
            ) => PlanFeature::Loyalty,
            default => null,
        };
    }
}
