<?php

namespace App\Http\Controllers;

use App\Actions\Tenants\RegisterTenant;
use App\Http\Requests\TenantSignupRequest;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Public self-service signup page. Answers 404 while the signup is disabled.
 */
class TenantSignupController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        // Runs before the form request, so a disabled signup never validates input.
        return [new Middleware(function (Request $request, Closure $next) {
            abort_unless(RegisterTenant::isAvailable(), 404);

            return $next($request);
        })];
    }

    public function show(): Response
    {
        return response()->view('signup.create', [
            'productName' => (string) config('app.name'),
            'trialDays' => (int) config('tenant.trial_days'),
        ])->withHeaders(['Cache-Control' => 'no-store, private']);
    }

    public function store(TenantSignupRequest $request, RegisterTenant $registerTenant): RedirectResponse
    {
        $data = $request->validated();

        $registerTenant->handle(
            ['name' => $data['company_name'], 'document' => $data['document'], 'phone' => $data['phone'] ?? null],
            ['name' => $data['owner_name'], 'email' => $data['email']],
        );

        // Same answer whether the company was created or the data already existed.
        return redirect()
            ->route('signup.show')
            ->with('signup_email', $data['email']);
    }
}
