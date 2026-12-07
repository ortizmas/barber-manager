<?php

use App\Http\Middleware\EnsureCompanySupportSession;
use App\Http\Middleware\EnsureTenantContext;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->preventRequestForgery(except: ['webhooks/stripe']);

        $middleware->web(append: EnsureCompanySupportSession::class);

        $middleware->alias([
            'tenant' => EnsureTenantContext::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->routeIs('public-booking.show', 'public-booking.store') || $request->expectsJson()) {
                return null;
            }

            return response()->view('errors.feature-unavailable', [
                'icon' => Heroicon::OutlinedCalendarDays,
                'title' => 'Agendamento online indisponível',
                'description' => 'Confirme o endereço com a barbearia ou fale diretamente com a equipe para agendar um atendimento.',
            ], 404, ['Cache-Control' => 'no-store, private']);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
