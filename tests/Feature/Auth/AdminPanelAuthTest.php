<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_a_detached_company_account_cannot_access_platform_resources(): void
    {
        $user = User::factory()->create()->assignRole(Role::Owner->value);
        $master = User::factory()->create()->assignRole(Role::Master->value);

        $this->actingAs($user)->get('/admin/platform-users')->assertForbidden();
        $this->assertFalse(Gate::forUser($user)->allows('update', $master));
        $this->assertFalse(Gate::forUser($user)->allows('viewAny', Branch::class));
    }

    public function test_company_with_users_cannot_be_permanently_deleted(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->forTenant($tenant)->create();
        $master = User::factory()->create()->assignRole(Role::Master->value);

        $this->assertFalse(Gate::forUser($master)->allows('forceDelete', $tenant));

        try {
            DB::transaction(fn () => $tenant->forceDelete());
            self::fail('O PostgreSQL permitiu excluir uma empresa com contas vinculadas.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }
    }

    public function test_master_mfa_secret_is_encrypted_and_the_panel_requires_setup_when_enabled(): void
    {
        config(['security.master_mfa_required' => true]);
        $user = User::factory()->create()->assignRole(Role::Master->value);
        $user->saveAppAuthenticationSecret('test-secret');

        $this->assertTrue(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired());
        $this->assertNotSame('test-secret', DB::table('users')->where('id', $user->id)->value('app_authentication_secret'));
        $this->assertSame('test-secret', $user->fresh()->getAppAuthenticationSecret());
        $this->assertArrayNotHasKey('app_authentication_secret', $user->fresh()->toArray());
    }

    public function test_master_mfa_is_optional_outside_production(): void
    {
        $this->assertFalse(app()->isProduction());
        $this->assertFalse(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired());

        $user = User::factory()->create()->assignRole(Role::Master->value);

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_master_mfa_is_always_required_in_production(): void
    {
        config(['security.master_mfa_required' => false]);
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            $this->assertTrue(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired());
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }
    }

    public function test_master_can_enable_mfa_from_the_profile_page(): void
    {
        app()->setLocale('pt_BR');
        $user = User::factory()->create()->assignRole(Role::Master->value);

        $this->actingAs($user)->get('/admin/profile')->assertOk()
            ->assertSee('App autenticador')
            ->assertSee('Desativado');

        $this->assertNull($user->fresh()->getAppAuthenticationSecret());
    }

    public function test_enrolled_master_stays_signed_out_until_the_second_factor(): void
    {
        $user = User::factory()->create()->assignRole(Role::Master->value);
        $user->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret());

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertGuest();
    }

    public function test_production_check_rejects_the_development_configuration(): void
    {
        $this->artisan('security:check-production')
            ->expectsOutput('[FALHA] Ambiente de produção')
            ->assertFailed();
    }

    public function test_login_page_sends_headers_to_prevent_framing(): void
    {
        $this->get('/admin/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_private_storage_requires_signed_upload_and_download_requests(): void
    {
        $this->get('/storage/arquivo-de-teste.txt')->assertForbidden()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->put('/storage/arquivo-de-teste.txt', ['content' => 'teste'])->assertForbidden();
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_the_login_page_is_accessible_to_guests(): void
    {
        $this->get('/admin/login')->assertOk();
    }

    public function test_an_active_master_user_can_access_the_panel(): void
    {
        $user = User::factory()->create()->assignRole(Role::Master->value);

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_an_inactive_master_user_is_denied_access_to_the_panel(): void
    {
        $user = User::factory()->inactive()->create()->assignRole(Role::Master->value);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_a_tenant_user_is_denied_access_to_the_master_panel(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_an_active_master_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create()->assignRole(Role::Master->value);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $user = User::factory()->create()->assignRole(Role::Master->value);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'senha-incorreta',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_a_tenant_user_cannot_log_in_to_the_master_panel(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_an_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create()->assignRole(Role::Master->value);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_an_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create()->assignRole(Role::Master->value);

        $this->actingAs($user)->post('/admin/logout')->assertRedirect('/admin/login');

        $this->assertGuest();
    }
}
