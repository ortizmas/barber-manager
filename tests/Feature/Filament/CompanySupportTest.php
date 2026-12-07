<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Filament\Resources\Tenants\Pages\ListTenants;
use App\Models\SupportSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\CompanySupport;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class CompanySupportTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_master_can_enter_and_leave_support_with_audited_identity(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->create();
        $owner->assignRole(Role::Owner->value);
        $master = $this->master();

        $masterPage = $this->actingAs($master)->get('/admin/tenants')->assertOk();
        $this->startSupport($master, $tenant, $owner);

        $support = SupportSession::query()->sole();
        $this->assertSame($master->id, $support->master_id);
        $this->assertSame($owner->id, $support->user_id);
        $this->assertSame($tenant->id, $support->tenant_id);
        $this->assertSame('Verificar o acesso à agenda', $support->reason);
        $this->assertTrue($support->started_at->addMinutes(30)->equalTo($support->expires_at));
        $this->assertAuthenticatedAs($owner);

        $this->get('/painel/'.$tenant->slug)->assertOk()->assertSee('Encerrar suporte');
        $this->post(route('company.reports.export', ['tenant' => $tenant, 'report' => 'gerencial']), [
            'from' => now()->toDateString(),
            'until' => now()->toDateString(),
            'grouping' => 'professional',
        ])->assertOk();
        $this->assertDatabaseHas('report_exports', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'support_session_id' => $support->id,
        ]);
        $this->get('/painel/'.$other->slug)->assertNotFound();
        $this->get('/admin/tenants')->assertForbidden();
        $this->updatePage($masterPage, ListTenants::class, [])->assertForbidden();

        $this->post(route('company-support.stop'))
            ->assertRedirect(route('filament.admin.resources.tenants.index'));

        $this->assertAuthenticatedAs($master);
        $this->assertNotNull($support->refresh()->ended_at);
        $this->assertFalse(Gate::forUser($master)->allows('forceDelete', $tenant));
        $this->assertTrue(Gate::forUser($master)->allows('forceDelete', $other));
        $this->get('/admin/tenants')->assertOk();

        $history = Livewire::test(ListTenants::class)
            ->mountAction(TestAction::make('supportHistory')->table($tenant));

        $this->assertStringContainsString(
            'Verificar o acesso à agenda',
            json_encode($history->effects['partials'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );
    }

    public function test_support_cannot_start_as_an_owner_or_an_unprivileged_platform_user(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->create();
        $owner->assignRole(Role::Owner->value);

        foreach ([$owner, User::factory()->create()] as $unauthorized) {
            $this->actingAs($unauthorized)->get('/admin/tenants')->assertForbidden();
            $this->post(route('company-support.stop'))->assertForbidden();
        }

        $this->assertDatabaseCount('support_sessions', 0);
    }

    public function test_master_cannot_submit_a_user_from_another_company_or_an_inactive_user(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $foreign = User::factory()->forTenant($other)->create();
        $inactive = User::factory()->forTenant($tenant)->create(['is_active' => false]);

        $this->actingAs($this->master())->get('/admin/tenants')->assertOk();

        foreach ([$foreign, $inactive] as $user) {
            Livewire::test(ListTenants::class)
                ->callAction(TestAction::make('support')->table($tenant), data: [
                    'user_id' => $user->id,
                    'reason' => 'Revisar configurações',
                    'current_password' => 'password',
                ])
                ->assertHasErrors();
        }

        $this->assertDatabaseCount('support_sessions', 0);
    }

    public function test_support_requires_the_current_master_password(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->create();
        $master = $this->master();
        $this->actingAs($master)->get('/admin/tenants')->assertOk();

        Livewire::test(ListTenants::class)
            ->callAction(TestAction::make('support')->table($tenant), data: [
                'user_id' => $owner->id,
                'reason' => 'Revisar configurações',
                'current_password' => 'senha-incorreta',
            ])->assertHasErrors();

        $this->assertAuthenticatedAs($master);
        $this->assertDatabaseEmpty('support_sessions');
    }

    public function test_support_inherits_the_selected_users_permissions(): void
    {
        $tenant = Tenant::factory()->create();
        $barber = User::factory()->forTenant($tenant)->create();
        $barber->assignRole(Role::Barber->value);

        $this->startSupport($this->master(), $tenant, $barber);

        $this->get('/painel/'.$tenant->slug)->assertOk();
        $this->get('/painel/'.$tenant->slug.'/receitas-e-despesas')->assertForbidden();
    }

    public function test_master_cannot_start_support_when_trial_has_expired(): void
    {
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->subDay()]);
        $user = User::factory()->forTenant($tenant)->create();
        $master = $this->master();

        $this->actingAs($master)->get('/admin/tenants')->assertOk();

        Livewire::test(ListTenants::class)
            ->callAction(TestAction::make('support')->table($tenant), data: [
                'user_id' => $user->id,
                'reason' => 'Verificar o acesso à agenda',
                'current_password' => 'password',
            ])->assertHasErrors();

        $this->assertAuthenticatedAs($master);
        $this->assertDatabaseCount('support_sessions', 0);
    }

    public function test_expired_support_rejects_the_next_request_and_clears_the_session(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();

        $this->startSupport($this->master(), $tenant, $user);
        $this->travel(31)->minutes();

        $this->get('/painel/'.$tenant->slug)
            ->assertRedirect(route('filament.admin.auth.login'))
            ->assertSessionMissing(CompanySupport::SESSION_KEY);

        $this->assertGuest();
        $this->assertNotNull(SupportSession::query()->sole()->ended_at);
    }

    public function test_revoking_master_permission_ends_support_without_restoring_master(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->forTenant($tenant)->create();
        $master = $this->master();

        $this->startSupport($master, $tenant, $user);
        $master->removeRole(Role::Master->value);

        $this->post(route('company-support.stop'))->assertForbidden();
        $this->assertGuest();
        $this->assertNotNull(SupportSession::query()->sole()->ended_at);
    }

    private function master(): User
    {
        $master = User::factory()->create();
        $master->assignRole(Role::Master->value);

        return $master;
    }

    private function startSupport(User $master, Tenant $tenant, User $user): void
    {
        $this->actingAs($master)->get('/admin/tenants')->assertOk();

        Livewire::test(ListTenants::class)
            ->callAction(TestAction::make('support')->table($tenant), data: [
                'user_id' => $user->id,
                'reason' => 'Verificar o acesso à agenda',
                'current_password' => 'password',
            ])->assertHasNoErrors()->assertRedirect('/painel/'.$tenant->slug);
    }
}
