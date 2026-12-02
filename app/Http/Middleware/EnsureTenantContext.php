<?php

namespace App\Http\Middleware;

use App\Services\Subscriptions\SubscriptionBilling;
use App\Services\Subscriptions\TenantTrial;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolver;
use Closure;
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
            }

            return $next($request);
        } finally {
            $context->set($previous);
        }
    }
}
