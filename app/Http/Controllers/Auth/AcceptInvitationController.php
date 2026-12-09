<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Handles the invitation acceptance: a company user defines their password
 * through a signed, single-use link sent by e-mail.
 */
class AcceptInvitationController extends Controller
{
    public function show(Request $request, User $user): Response
    {
        $this->ensureValidInvitation($request, $user);

        return response()->view('auth.accept-invitation', [
            'user' => $user,
            'tenant' => $user->tenant,
            'action' => $request->fullUrl(),
        ])->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $owner = DB::transaction(function () use ($request, $user): User {
            $owner = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $this->ensureValidInvitation($request, $owner);

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
            ]);

            $owner->forceFill([
                'name' => $data['name'],
                'password' => $data['password'],
                'email_verified_at' => now(),
            ]);
            $owner->setRememberToken(Str::random(60));
            $owner->saveOrFail();

            Password::broker()->deleteToken($owner);

            return $owner;
        });

        event(new PasswordReset($owner));

        return redirect()
            ->route('home')
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'])
            ->with('status', 'Sua senha foi definida com sucesso. Você já pode acessar a plataforma.');
    }

    /**
     * Ensures the user is an active user of an active company (never a platform
     * user) and the token is still valid for the signed link. Aborts with 403
     * otherwise.
     */
    private function ensureValidInvitation(Request $request, User $user): void
    {
        $token = $request->query('token');

        abort_unless($user->is_active && $user->tenant?->isActive(), 403, 'Convite inválido.');
        abort_if($user->tenant_id === null || $user->isMaster(), 403, 'Convite inválido.');
        abort_unless(
            is_string($token) && $token !== '' && Password::broker()->tokenExists($user, $token),
            403,
            'Convite inválido ou expirado.',
        );
    }
}
