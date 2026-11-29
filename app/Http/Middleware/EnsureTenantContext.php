<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves and activates the tenant context for the current request.
 *
 * The context is always cleared before resolving and after the response,
 * so a request never inherits a tenant from a previous lifecycle.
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
        $context->forget();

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

            $context->set($tenant);
        }

        try {
            return $next($request);
        } finally {
            $context->forget();
        }
    }
}
