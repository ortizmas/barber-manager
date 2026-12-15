<?php

use App\Http\Controllers\AppointmentConfirmationController;
use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\TenantSignupController;
use App\Http\Middleware\ResolvePublicBookingTenant;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

Route::view('/pagamento-assinatura/retorno', 'billing.checkout-return')->name('saas.checkout.return');

Route::get('/', HomeController::class)->name('home');

/*
 * Self-service company signup (TASK-093). Answers 404 while
 * `tenant.self_signup.enabled` is off. Submissions are rate limited per IP.
 */
Route::get('cadastro', [TenantSignupController::class, 'show'])
    ->middleware('throttle:60,1,signup-read')
    ->name('signup.show');

Route::post('cadastro', [TenantSignupController::class, 'store'])
    ->middleware('throttle:5,10,signup-write')
    ->name('signup.store');

/*
 * Invitation acceptance for company owners. The routes are protected by the
 * `signed` middleware (temporary signed link) and rate limited because they
 * are publicly reachable.
 */
Route::middleware('throttle:30,1')
    ->prefix('convite')
    ->name('tenant.invitation.')
    ->group(function (): void {
        Route::get('{user}', [AcceptInvitationController::class, 'show'])
            ->middleware('signed')
            ->name('accept');

        Route::post('{user}', [AcceptInvitationController::class, 'store'])
            ->middleware('signed')
            ->name('store');
    });

Route::prefix('agendar/{tenant:slug}')
    ->name('public-booking.')
    ->middleware(ResolvePublicBookingTenant::class)
    ->group(function (): void {
        Route::get('/', [PublicBookingController::class, 'show'])
            ->middleware('throttle:60,1,public-booking-read')
            ->name('show');

        Route::post('/', [PublicBookingController::class, 'store'])
            ->middleware('throttle:8,1,public-booking-write')
            ->name('store');
    });

Route::match(['GET', 'POST'], 'confirmar-agendamento/{tenant:slug}/{appointment}/{token}', AppointmentConfirmationController::class)
    ->whereNumber('appointment')
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:30,1,appointment-confirmation')
    ->name('appointment-confirmation.show');

Route::post('painel/{tenant:slug}/relatorios/{report}/exportar', ReportExportController::class)
    ->middleware(['tenant', 'throttle:10,1,report-exports'])
    ->name('company.reports.export');

Route::post('suporte/encerrar', fn () => abort(403))->name('company-support.stop');
