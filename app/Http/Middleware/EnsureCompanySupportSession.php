<?php

namespace App\Http\Middleware;

use App\Services\Support\CompanySupport;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanySupportSession
{
    public function __construct(private readonly CompanySupport $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has(CompanySupport::SESSION_KEY)) {
            return $next($request);
        }

        $support = $this->service->current();

        if (! $this->service->isValid($support)) {
            $this->service->end($support);

            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->route('filament.admin.auth.login');
            }

            abort(403, 'A sessão de suporte foi encerrada.');
        }

        if ($request->routeIs('company-support.stop', 'filament.app.auth.logout')) {
            $this->service->end($support, returnToMaster: true);

            return redirect()->route('filament.admin.resources.tenants.index');
        }

        abort_if($request->routeIs('filament.admin.*', 'filament.app.auth.*'), 403);

        $request->attributes->set(CompanySupport::SESSION_KEY, $support);

        return $next($request);
    }
}
