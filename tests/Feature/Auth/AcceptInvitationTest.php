<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AcceptInvitationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: string}
     */
    private function invitedOwner(): array
    {
        $this->seed(RolePermissionSeeder::class);

        $tenant = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->unverified()->create();
        $owner->assignRole(Role::Owner->value);

        return [$owner, Password::broker()->createToken($owner)];
    }

    private function signedUrl(User $user, string $token, ?\DateTimeInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'tenant.invitation.accept',
            $expiresAt ?? now()->addDay(),
            ['user' => $user->getKey(), 'token' => $token],
        );
    }

    public function test_the_acceptance_page_renders_with_a_valid_link(): void
    {
        [$owner, $token] = $this->invitedOwner();

        $this->get($this->signedUrl($owner, $token))
            ->assertOk()
            ->assertSee('Definir senha de acesso');
    }

    public function test_the_owner_can_define_the_password(): void
    {
        [$owner, $token] = $this->invitedOwner();

        $this->post($this->signedUrl($owner, $token), [
            'name' => 'João Atualizado',
            'password' => 'senha-secreta-1',
            'password_confirmation' => 'senha-secreta-1',
        ])->assertRedirect(route('home'));

        $owner->refresh();

        $this->assertSame('João Atualizado', $owner->name);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertTrue(Hash::check('senha-secreta-1', $owner->password));
        $this->assertFalse(Password::broker()->tokenExists($owner, $token));
    }

    public function test_the_password_must_be_confirmed(): void
    {
        [$owner, $token] = $this->invitedOwner();

        $this->post($this->signedUrl($owner, $token), [
            'name' => 'João Atualizado',
            'password' => 'senha-secreta-1',
            'password_confirmation' => 'outra-senha',
        ])->assertSessionHasErrors('password');

        $this->assertNull($owner->refresh()->email_verified_at);
    }

    public function test_an_unsigned_link_is_rejected(): void
    {
        [$owner, $token] = $this->invitedOwner();

        $this->get(route('tenant.invitation.accept', ['user' => $owner->getKey(), 'token' => $token]))
            ->assertForbidden();
    }

    public function test_an_expired_link_is_rejected(): void
    {
        [$owner, $token] = $this->invitedOwner();

        $this->get($this->signedUrl($owner, $token, now()->subMinute()))
            ->assertForbidden();
    }

    public function test_an_invalid_token_is_rejected(): void
    {
        [$owner] = $this->invitedOwner();

        $this->get($this->signedUrl($owner, 'token-invalido'))
            ->assertForbidden();
    }

    public function test_a_master_user_cannot_accept_an_invitation(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $master = User::factory()->create();
        $token = Password::broker()->createToken($master);

        $this->get($this->signedUrl($master, $token))->assertForbidden();
    }
}
