<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Handles the invitation acceptance: the company owner defines their password
 * through a signed, single-use link sent by e-mail.
 *
 * The tenant panel does not exist yet (TASK-023), so the acceptance page is
 * self-contained. Once the panel is available, the redirect target can point
 * to the company login.
 */
class AcceptInvitationController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $this->ensureValidInvitation($request, $user);

        return view('auth.accept-invitation', [
            'user' => $user,
            'tenant' => $user->tenant,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $this->ensureValidInvitation($request, $user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        DB::transaction(function () use ($user, $data): void {
            $user->forceFill([
                'name' => $data['name'],
                'password' => $data['password'],
                'email_verified_at' => now(),
            ])->save();

            Password::broker()->deleteToken($user);

            event(new PasswordReset($user));
        });

        return redirect()
            ->route('home')
            ->with('status', 'Sua senha foi definida com sucesso. Você já pode acessar a plataforma.');
    }

    /**
     * Ensures the user is a company owner and the token is still valid for the
     * signed link. Aborts with 403 otherwise.
     */
    private function ensureValidInvitation(Request $request, User $user): void
    {
        $token = (string) $request->query('token', '');

        abort_if($user->isMaster(), 403, 'Convite inválido.');
        abort_unless($user->hasRole(Role::Owner->value), 403, 'Convite inválido.');
        abort_unless(
            $token !== '' && Password::broker()->tokenExists($user, $token),
            403,
            'Convite inválido ou expirado.',
        );
    }
}
