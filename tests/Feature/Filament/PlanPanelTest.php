<?php

namespace Tests\Feature\Filament;

use App\Actions\Plans\SavePlan;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Resources\Plans\Pages\CreatePlan;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlanPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_master_creates_and_updates_a_plan_and_can_filter_inactive_plans(): void
    {
        $this->actingAs($this->master());
        $page = $this->get('/admin/planos/create')->assertOk();
        $this->updatePage($page, CreatePlan::class, [
            'data.code' => ' Essencial-Mensal ',
            'data.name' => 'Essencial',
            'data.billing_interval' => 'monthly',
            'data.price' => '99,90',
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $plan = Plan::query()->sole();
        $this->assertSame('essencial-mensal', $plan->code);
        $this->assertSame('99.90', $plan->price);

        $page = $this->get('/admin/planos/'.$plan->id.'/edit')->assertOk();
        $this->updatePage($page, EditPlan::class, [
            'data.code' => 'alterado',
            'data.price' => '1200',
            'data.billing_interval' => 'annual',
            'data.is_active' => false,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id, 'code' => 'essencial-mensal', 'price' => '1200.00',
            'billing_interval' => 'annual', 'is_active' => false,
        ]);
        $page = $this->get('/admin/planos')->assertOk()->assertSee('essencial-mensal');
        $this->updatePage($page, ListPlans::class, ['tableFilters.is_active.value' => '1'])
            ->assertOk()->assertDontSee('essencial-mensal');
    }

    public function test_rejects_invalid_values_and_reserves_a_code_after_deactivation(): void
    {
        $this->actingAs($this->master());
        $action = app(SavePlan::class);
        $plan = $action->handle(['is_active' => false, 'price' => '0,00'] + $this->plan());
        $this->assertSame('0.00', $plan->price);

        foreach ([
            ['price', '-0,01'], ['price', '10,001'], ['price', '10000000000'],
            ['code', ' BASICO '], ['code', 'basico mensal'], ['billing_interval', 'daily'],
        ] as [$field, $value]) {
            try {
                $action->handle([$field => $value] + ['code' => 'outro'] + $this->plan());
                self::fail('O plano deveria ser rejeitado.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('data.'.$field, $exception->errors());
            }
        }

        try {
            DB::transaction(fn () => DB::table('plans')->where('id', $plan->id)->update(['price' => '-0.01']));
            self::fail('O PostgreSQL aceitou um preço negativo.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }

        $this->assertDatabaseCount('plans', 1);
    }

    public function test_requires_a_master_account_and_permission_including_after_hydration(): void
    {
        $master = $this->master();
        $this->actingAs($master);
        $plan = app(SavePlan::class)->handle($this->plan());
        $page = $this->get('/admin/planos')->assertOk();
        $edit = $this->get('/admin/planos/'.$plan->id.'/edit')->assertOk();
        $master->syncRoles([]);
        $this->updatePage($page, ListPlans::class, ['tableSearch' => 'basico'])->assertForbidden();
        $this->updatePage($edit, EditPlan::class, ['data.name' => 'Alterado'], 'save')->assertForbidden();
        $this->get('/admin/planos/create')->assertForbidden();

        foreach (Tenant::factory()->count(2)->create() as $tenant) {
            $user = User::factory()->forTenant($tenant)->create()->assignRole(Role::Owner->value);
            $user->givePermissionTo(Permission::PlansManage->value);
            $this->actingAs($user);
            $this->get('/admin/planos/'.$plan->id.'/edit')->assertForbidden();
            $this->get('/painel/'.$tenant->slug.'/planos')->assertNotFound();
            try {
                app(TenantContext::class)->run($tenant, fn () => app(SavePlan::class)->handle($this->plan(), $plan));
                self::fail('O tenant não deveria acessar o catálogo.');
            } catch (AuthorizationException $exception) {
                $this->assertSame('Básico', $plan->refresh()->name);
            }
        }
    }

    private function master(): User
    {
        return User::factory()->create(['tenant_id' => null])->assignRole(Role::Master->value);
    }

    private function plan(): array
    {
        return [
            'name' => 'Básico', 'code' => 'basico', 'price' => '49.90',
            'billing_interval' => 'monthly', 'is_active' => true,
        ];
    }
}
