<?php

namespace Tests\Feature\Tenancy;

use App\Actions\Tenants\OnboardTenant;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantOwnerInvitation;
use App\Support\Tenancy\TenantScope;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class OnboardTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_it_creates_the_company_the_main_branch_and_the_owner(): void
    {
        Notification::fake();

        $tenant = app(OnboardTenant::class)->handle(
            ['name' => 'Barbearia Alfa', 'email' => 'contato@alfa.test'],
            ['name' => 'João Silva', 'email' => 'joao@alfa.test'],
        );

        $this->assertSame('barbearia-alfa', $tenant->slug);

        $branch = Branch::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->first();

        $this->assertNotNull($branch);
        $this->assertSame('Barbearia Alfa', $branch->name);
        $this->assertTrue($branch->is_active);

        $owner = User::query()->where('email', 'joao@alfa.test')->first();

        $this->assertNotNull($owner);
        $this->assertSame($tenant->id, $owner->tenant_id);
        $this->assertTrue($owner->hasRole(Role::Owner->value));
        $this->assertTrue($owner->is_active);
        $this->assertNull($owner->email_verified_at);

        Notification::assertSentTo($owner, TenantOwnerInvitation::class);
    }

    public function test_it_uses_the_informed_branch_name(): void
    {
        Notification::fake();

        $tenant = app(OnboardTenant::class)->handle(
            ['name' => 'Barbearia Beta'],
            ['name' => 'Maria Souza', 'email' => 'maria@beta.test'],
            'Unidade Centro',
        );

        $branch = Branch::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->first();

        $this->assertSame('Unidade Centro', $branch->name);
    }

    public function test_it_rolls_back_everything_when_the_owner_cannot_be_created(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'joao@alfa.test']);

        try {
            app(OnboardTenant::class)->handle(
                ['name' => 'Barbearia Gama'],
                ['name' => 'João Silva', 'email' => 'joao@alfa.test'],
            );

            $this->fail('The onboarding should have failed on the duplicated e-mail.');
        } catch (QueryException) {
            // Expected: the unique constraint on users.email is violated.
        }

        $tenant = Tenant::query()->where('slug', 'barbearia-gama')->first();

        $this->assertNull($tenant);
        $this->assertSame(0, Branch::withoutGlobalScope(TenantScope::class)->count());
        Notification::assertNothingSent();
    }

    public function test_the_invitation_mail_links_to_a_working_acceptance_page(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->unverified()->create();
        $owner->assignRole(Role::Owner->value);

        $token = Password::broker()->createToken($owner);

        $mail = (new TenantOwnerInvitation($token))->toMail($owner);

        $this->assertNotNull($mail->actionUrl);
        $this->assertStringContainsString('convite/'.$owner->getKey(), $mail->actionUrl);

        $this->get($mail->actionUrl)
            ->assertOk()
            ->assertSee('Definir senha de acesso');
    }
}
