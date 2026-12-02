<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertSee('Definir senha de acesso');
    }

    public function test_the_owner_can_define_the_password(): void
    {
        [$owner, $token] = $this->invitedOwner();
        $owner->setRememberToken('previous-remember-token');
        $owner->saveOrFail();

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
        $this->assertNotSame('previous-remember-token', $owner->getRememberToken());
        $password = $owner->password;
        $this->post($this->signedUrl($owner, $token), [
            'name' => 'Nome de reenvio',
            'password' => 'senha-secreta-2',
            'password_confirmation' => 'senha-secreta-2',
        ])->assertForbidden();
        $this->assertSame($password, $owner->refresh()->password);
    }

    public function test_inactive_owner_and_suspended_company_cannot_consume_an_invitation(): void
    {
        [$owner, $token] = $this->invitedOwner();
        $link = $this->signedUrl($owner, $token);
        $credentials = [
            'name' => 'Nome atualizado',
            'password' => 'senha-secreta-1',
            'password_confirmation' => 'senha-secreta-1',
        ];

        $owner->update(['is_active' => false]);
        $this->get($link)->assertForbidden();
        $this->post($link, $credentials)->assertForbidden();

        $owner->update(['is_active' => true]);
        $owner->tenant->update(['status' => TenantStatus::Suspended]);
        $this->get($link)->assertForbidden();
        $this->post($link, $credentials)->assertForbidden();

        $this->assertTrue(Password::broker()->tokenExists($owner, $token));
        $this->assertNull($owner->refresh()->email_verified_at);
    }

    public function test_invitation_token_is_encrypted_in_database_queue_payload(): void
    {
        [$owner, $token] = $this->invitedOwner();
        $owner->notify((new TenantOwnerInvitation($token))->onConnection('database'));
        $job = DB::table('jobs')->sole();

        $this->assertStringNotContainsString($token, $job->payload);
        $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringContainsString($token, app('encrypter')->decrypt($payload['data']['command']));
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
