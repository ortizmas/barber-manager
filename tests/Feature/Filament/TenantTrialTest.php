<?php

namespace Tests\Feature\Filament;

use App\Actions\Subscriptions\CancelSubscription;
use App\Actions\Subscriptions\CreateSubscription;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\UpdateTenant;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Filament\Company\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Tenants\Pages\EditTenant;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantTrialTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));
    }

    public function test_expires_at_the_exact_instant_and_rechecks_open_livewire_pages(): void
    {
        $tenant = Tenant::factory()->create([
            'timezone' => 'America/Manaus', 'trial_ends_at' => now()->addMinute(), 'public_booking_enabled' => true,
        ]);
        $other = Tenant::factory()->create(['public_booking_enabled' => true]);
        $this->signIn($tenant);

        $this->get('/painel/'.$tenant->slug)->assertOk()->assertSee('Período de teste')->assertSee('07/12/2026 10:01');
        $page = $this->get('/painel/'.$tenant->slug.'/clientes')->assertOk();
        $this->get('/agendar/'.$tenant->slug)->assertOk();

        $this->travel(1)->minute();
        $this->get('/painel/'.$tenant->slug.'/clientes')->assertForbidden()->assertSee('O período de teste terminou');
        $this->updatePage($page, ListCustomers::class, ['tableSearch' => 'Cliente'])->assertForbidden();
        $this->get('/agendar/'.$tenant->slug)->assertNotFound();
        $this->assertSame(TenantStatus::Active, $tenant->refresh()->status);

        $this->signIn($other);
        $this->get('/painel/'.$other->slug.'/clientes')->assertOk();
        $this->get('/agendar/'.$other->slug)->assertOk();
    }

    public function test_an_active_subscription_restores_access_but_future_or_canceled_subscriptions_do_not(): void
    {
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->subMinute(), 'public_booking_enabled' => true]);
        $owner = $this->signIn($tenant);
        $this->get('/painel/'.$tenant->slug)->assertForbidden();

        $master = $this->signIn();
        $plan = Plan::query()->create(['code' => 'mensal', 'name' => 'Mensal', 'price' => '30.00', 'billing_interval' => 'monthly']);
        $data = ['tenant_id' => $tenant->id, 'plan_id' => $plan->id];
        $subscription = app(CreateSubscription::class)->handle(['starts_on' => '2026-12-08'] + $data, (string) Str::uuid());

        $this->actingAs($owner);
        $this->get('/painel/'.$tenant->slug)->assertForbidden();

        $this->travelTo(CarbonImmutable::parse('2026-12-08 03:00:00 UTC'));
        $this->get('/painel/'.$tenant->slug)->assertOk()->assertDontSee('O teste termina');
        $this->get('/agendar/'.$tenant->slug)->assertOk();

        $this->actingAs($master);
        app(CancelSubscription::class)->handle($subscription, 'Solicitação da empresa');
        $this->actingAs($owner);
        $this->get('/painel/'.$tenant->slug)->assertForbidden();
    }

    public function test_master_extension_uses_the_company_timezone_and_audits_the_change(): void
    {
        $tenant = Tenant::factory()->create(['timezone' => 'America/Manaus', 'trial_ends_at' => now()->subDay()]);
        $master = $this->signIn();
        $page = $this->get('/admin/tenants/'.$tenant->slug.'/edit')->assertOk();
        $this->updatePage($page, EditTenant::class, ['data.trial_ends_at' => '2026-12-10 10:30:00'], 'save')->assertOk();
        $this->assertDatabaseHas('tenant_trial_changes', [
            'tenant_id' => $tenant->id, 'created_by' => $master->id,
            'previous_ends_at' => '2026-12-06 14:00:00', 'new_ends_at' => '2026-12-10 14:30:00',
        ]);
        $this->signIn($tenant);
        $this->get('/painel/'.$tenant->slug)->assertOk()->assertSee('10/12/2026 10:30');
        $this->get('/admin/tenants/'.$tenant->slug.'/edit')->assertForbidden();
    }

    public function test_default_length_is_configurable_and_invalid_trial_dates_are_rejected(): void
    {
        config(['tenant.trial_days' => 3]);
        $tenant = app(CreateTenant::class)->handle(['name' => 'Empresa com teste']);
        $this->assertSame('2026-12-10 14:00:00', $tenant->trial_ends_at->toDateTimeString());

        try {
            app(UpdateTenant::class)->handle($tenant, ['trial_ends_at' => '2026-02-31 12:00:00']);
            self::fail('A data inválida deveria ser rejeitada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.trial_ends_at', $exception->errors());
        }
        $this->assertDatabaseEmpty('tenant_trial_changes');
    }

    private function signIn(?Tenant $tenant = null): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant?->id])->assignRole(($tenant === null ? Role::Master : Role::Owner)->value);
        $this->actingAs($user);

        return $user;
    }
}
