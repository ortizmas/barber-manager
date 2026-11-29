<?php

use App\Http\Controllers\Auth\AcceptInvitationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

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
