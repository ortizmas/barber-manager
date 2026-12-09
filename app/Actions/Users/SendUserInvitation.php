<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use Illuminate\Support\Facades\Password;

/**
 * Sends a company user the invitation e-mail with a single-use link to set
 * their own password.
 */
class SendUserInvitation
{
    public function handle(User $user): void
    {
        $token = Password::broker()->createToken($user);

        $user->notify(new TenantOwnerInvitation($token));
    }
}
