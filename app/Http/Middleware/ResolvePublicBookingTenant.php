<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ResolvePublicBookingTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');

        abort_unless($tenant instanceof Tenant && Gate::allows('bookPublicly', $tenant), 404);

        $response = app(TenantContext::class)->run($tenant, fn () => $next($request));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
