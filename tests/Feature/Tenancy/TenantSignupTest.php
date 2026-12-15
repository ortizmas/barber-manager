<?php

namespace Tests\Feature\Tenancy;

use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TenantSignupTest extends TestCase
{
    use RefreshDatabase;

    private const CNPJ = '11.222.333/0001-81';

    private const OTHER_CNPJ = '11.444.777/0001-61';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00 UTC'));
        config(['tenant.self_signup.enabled' => true, 'tenant.trial_days' => 14]);
        Notification::fake();
    }

    public function test_a_company_signs_up_and_starts_on_trial(): void
    {
        $this->get(route('signup.show'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Teste grátis por 14 dias');

        $this->post(route('signup.store'), $this->payload())
            ->assertRedirect(route('signup.show'))
            ->assertSessionHasNoErrors();

        $tenant = Tenant::query()->where('document', '11222333000181')->sole();
        $this->assertSame('Barbearia Nova', $tenant->name);
        $this->assertSame('barbearia-nova', $tenant->slug);
        $this->assertSame('dono@nova.test', $tenant->email);
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertSame('2026-12-28 12:00:00', $tenant->trial_ends_at->toDateTimeString());
        $this->assertTrue($tenant->isOnTrial());

        $this->assertTrue(Branch::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->exists());

        $owner = User::query()->where('email', 'dono@nova.test')->sole();
        $this->assertSame($tenant->id, $owner->tenant_id);
        $this->assertTrue($owner->hasRole(Role::Owner->value));
        $this->assertNull($owner->email_verified_at);
        Notification::assertSentTo($owner, TenantOwnerInvitation::class);

        $this->get(route('signup.show'))->assertSee('Confira o seu e-mail')->assertSee('dono@nova.test');
    }

    public function test_the_owner_verifies_the_email_before_the_first_access(): void
    {
        $this->post(route('signup.store'), $this->payload());
        $owner = User::query()->where('email', 'dono@nova.test')->sole();
        $tenant = $owner->tenant;

        // Without the e-mail link there is no known password and no session.
        $this->get('/painel/'.$tenant->slug)->assertRedirect();
        $this->assertNull($owner->refresh()->email_verified_at);

        $token = null;
        Notification::assertSentTo($owner, TenantOwnerInvitation::class, function (TenantOwnerInvitation $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $url = URL::temporarySignedRoute('tenant.invitation.accept', now()->addDay(), ['user' => $owner->id, 'token' => $token]);
        $this->post($url, [
            'name' => 'Dono da Nova',
            'password' => 'senha-segura-1',
            'password_confirmation' => 'senha-segura-1',
        ])->assertRedirect(route('home'));
        $this->get(route('home'))->assertSee('Sua senha foi definida com sucesso');

        $this->assertNotNull($owner->refresh()->email_verified_at);

        $this->actingAs($owner);
        $this->get('/painel/'.$tenant->slug)->assertOk()->assertSee('Período de teste');

        $this->travel(15)->days();
        $this->get('/painel/'.$tenant->slug)->assertForbidden()->assertSee('O período de teste terminou');
    }

    public function test_an_invalid_cnpj_is_rejected(): void
    {
        $this->from(route('signup.show'))
            ->post(route('signup.store'), $this->payload(['document' => '11.222.333/0001-00']))
            ->assertRedirect(route('signup.show'))
            ->assertSessionHasErrors('document');

        $this->assertSame(0, Tenant::query()->count());
        Notification::assertNothingSent();
    }

    public function test_required_fields_are_validated(): void
    {
        $this->post(route('signup.store'), [])
            ->assertSessionHasErrors(['company_name', 'document', 'owner_name', 'email']);

        $this->post(route('signup.store'), $this->payload(['email' => 'nao-e-email', 'phone' => 'abc']))
            ->assertSessionHasErrors(['email', 'phone']);
    }

    public function test_a_repeated_cnpj_gets_the_same_answer_without_creating_anything(): void
    {
        $existing = Tenant::factory()->create(['document' => '11222333000181', 'name' => 'Barbearia Antiga']);

        $response = $this->post(route('signup.store'), $this->payload(['document' => '11222333000181', 'email' => 'outro@nova.test']));

        $response->assertRedirect(route('signup.show'))->assertSessionHasNoErrors();
        $this->assertSame(1, Tenant::query()->count());
        $this->assertFalse(User::query()->where('email', 'outro@nova.test')->exists());
        Notification::assertNothingSent();

        $this->get(route('signup.show'))
            ->assertSee('Confira o seu e-mail')
            ->assertDontSee('já cadastrado')
            ->assertDontSee($existing->name);
    }

    public function test_a_soft_deleted_company_still_holds_its_cnpj(): void
    {
        Tenant::factory()->create(['document' => '11222333000181'])->delete();

        $this->post(route('signup.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(0, Tenant::query()->count());
        Notification::assertNothingSent();
    }

    public function test_a_repeated_email_gets_the_same_answer_without_creating_anything(): void
    {
        $other = Tenant::factory()->create();
        User::factory()->forTenant($other)->create(['email' => 'dono@nova.test']);

        $this->post(route('signup.store'), $this->payload(['email' => 'DONO@Nova.test']))
            ->assertRedirect(route('signup.show'))
            ->assertSessionHasNoErrors();

        $this->assertFalse(Tenant::query()->where('document', '11222333000181')->exists());
        Notification::assertNothingSent();
        $this->get(route('signup.show'))->assertSee('Confira o seu e-mail')->assertDontSee('já cadastrado');
    }

    public function test_submissions_are_rate_limited(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('signup.store'), $this->payload(['document' => 'invalido']))->assertRedirect();
        }

        $this->post(route('signup.store'), $this->payload())->assertTooManyRequests();
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_the_signup_answers_404_when_disabled(): void
    {
        config(['tenant.self_signup.enabled' => false]);

        $this->get(route('signup.show'))->assertNotFound();
        $this->post(route('signup.store'), $this->payload())->assertNotFound();
        $this->post(route('signup.store'), [])->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee(route('signup.show'));

        config(['tenant.self_signup.enabled' => true, 'tenant.trial_days' => 0]);
        $this->get(route('signup.show'))->assertNotFound();

        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_the_home_page_links_to_the_signup_when_enabled(): void
    {
        $this->get(route('home'))->assertOk()->assertSee(route('signup.show'))->assertSee('Testar grátis por 14 dias');
    }

    public function test_the_new_company_is_isolated_from_other_companies(): void
    {
        $other = Tenant::factory()->create();
        $otherOwner = User::factory()->forTenant($other)->create();
        $otherOwner->assignRole(Role::Owner->value);

        $this->post(route('signup.store'), $this->payload());
        $this->post(route('signup.store'), $this->payload(['company_name' => 'Barbearia Dois', 'document' => self::OTHER_CNPJ, 'email' => 'dono@dois.test']));

        $owner = User::query()->where('email', 'dono@nova.test')->sole();
        $second = User::query()->where('email', 'dono@dois.test')->sole();
        $this->assertNotSame($owner->tenant_id, $second->tenant_id);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($otherOwner);
        $this->get('/painel/'.$owner->tenant->slug)->assertNotFound();

        $this->flushSession();
        $this->actingAs($owner);
        $this->get('/painel/'.$owner->tenant->slug)->assertOk();
        $this->get('/painel/'.$other->slug)->assertNotFound();
        $this->get('/painel/'.$second->tenant->slug)->assertNotFound();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'company_name' => 'Barbearia Nova',
            'document' => self::CNPJ,
            'phone' => '(11) 98888-7777',
            'owner_name' => 'Dono da Nova',
            'email' => 'dono@nova.test',
        ];
    }
}
