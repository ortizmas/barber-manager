<?php

namespace Tests\Feature\Filament;

use App\Actions\ScheduleBlocks\SaveScheduleBlock;
use App\Enums\Role;
use App\Filament\Company\Resources\ScheduleBlocks\Pages\CreateScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\Pages\EditScheduleBlock;
use App\Filament\Company\Resources\ScheduleBlocks\Pages\ListScheduleBlocks;
use App\Models\Branch;
use App\Models\Professional;
use App\Models\ScheduleBlock;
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

class ScheduleBlockPanelTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $this->other = Tenant::factory()->create();
    }

    public function test_manager_can_create_edit_and_disable_a_block_in_local_time(): void
    {
        $this->signIn(Role::Manager);
        [$professional, $branch] = $this->targets($this->tenant);
        $page = $this->get($this->url('/criar'))->assertOk()->assertSee('America/Manaus');

        $this->updatePage($page, CreateScheduleBlock::class, [
            'data.professional_id' => $professional->id,
            'data.starts_at' => '2026-12-01T09:00',
            'data.ends_at' => '2026-12-02T18:30',
            'data.reason' => 'Treinamento',
            'data.tenant_id' => $this->other->id,
        ], 'create')->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $block = app(TenantContext::class)->run($this->tenant, fn () => ScheduleBlock::query()->sole());
        $this->assertSame($this->tenant->id, $block->tenant_id);
        $this->assertNull($block->branch_id);
        $this->assertTrue($block->is_active);
        $this->assertSame('2026-12-01 13:00:00', $block->starts_at->toDateTimeString());
        $this->assertSame('2026-12-02 22:30:00', $block->ends_at->toDateTimeString());
        $this->get($this->url())->assertOk()->assertSee('01/12/2026 09:00');

        $page = $this->get($this->url('/'.$block->id.'/editar'))->assertOk()->assertSee('2026-12-01T09:00');
        $this->updatePage($page, EditScheduleBlock::class, [
            'data.branch_id' => $branch->id,
            'data.is_active' => false,
        ], 'save')->assertOk();

        $this->assertDatabaseHas('schedule_blocks', [
            'id' => $block->id,
            'professional_id' => $professional->id,
            'branch_id' => $branch->id,
            'starts_at' => '2026-12-01 13:00:00',
            'ends_at' => '2026-12-02 22:30:00',
            'is_active' => false,
        ]);
    }

    public function test_list_and_livewire_are_scoped_and_edits_require_permission(): void
    {
        $local = $this->block($this->tenant, 'Bloqueio Local');
        $foreign = $this->block($this->other, 'Bloqueio Externo');
        $this->signIn(Role::Barber);

        $page = $this->get($this->url())->assertOk()->assertSee('Bloqueio Local')->assertDontSee('Bloqueio Externo');
        $this->updatePage($page, ListScheduleBlocks::class, ['tableSearch' => 'Bloqueio'])
            ->assertOk()->assertSee('Bloqueio Local')->assertDontSee('Bloqueio Externo');

        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/bloqueios')->assertNotFound();

        $page = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($page, EditScheduleBlock::class, ['data.is_active' => false], 'save')->assertForbidden();
        $this->assertDatabaseHas('schedule_blocks', ['id' => $local->id, 'is_active' => true]);
    }

    public function test_backend_accepts_branch_only_and_overlapping_blocks(): void
    {
        $this->signIn(Role::Manager);
        [$professional, $branch] = $this->targets($this->tenant);

        app(TenantContext::class)->run($this->tenant, function () use ($professional, $branch): void {
            $action = app(SaveScheduleBlock::class);
            $branchBlock = $action->handle(['branch_id' => $branch->id] + $this->localPeriod());
            $professionalBlock = $action->handle(['professional_id' => $professional->id] + $this->localPeriod());

            $this->assertNull($branchBlock->professional_id);
            $this->assertNull($professionalBlock->branch_id);
            $this->assertDatabaseCount('schedule_blocks', 2);
        });
    }

    public function test_backend_rejects_invalid_targets_and_periods(): void
    {
        $this->signIn(Role::Manager);
        [$professional] = $this->targets($this->tenant);
        [$foreignProfessional, $foreignBranch] = $this->targets($this->other);
        $period = $this->localPeriod();

        app(TenantContext::class)->run($this->tenant, function () use ($professional, $foreignProfessional, $foreignBranch, $period): void {
            $this->assertRejected($period, 'data.professional_id');
            $this->assertRejected(['professional_id' => $foreignProfessional->id] + $period, 'data.professional_id');
            $this->assertRejected(['branch_id' => $foreignBranch->id] + $period, 'data.branch_id');

            $data = ['professional_id' => $professional->id] + $period;
            $this->assertRejected(['ends_at' => '2026-12-01T08:59'] + $data, 'data.ends_at');
            $this->assertRejected(['ends_at' => $period['starts_at']] + $data, 'data.ends_at');
            $this->assertRejected(['starts_at' => '2026-02-30T09:00'] + $data, 'data.starts_at');
            $this->assertRejected(['starts_at' => '0000-01-01T09:00'] + $data, 'data.starts_at');
        });

        $this->assertDatabaseEmpty('schedule_blocks');
        $this->expectException(AuthorizationException::class);
        app(SaveScheduleBlock::class)->handle(['professional_id' => $professional->id] + $period);
    }

    public function test_backend_rejects_nonexistent_and_ambiguous_wall_times(): void
    {
        $this->signIn(Role::Manager);
        $this->tenant->update(['timezone' => 'America/New_York']);
        [$professional] = $this->targets($this->tenant);

        app(TenantContext::class)->run($this->tenant, function () use ($professional): void {
            $data = ['professional_id' => $professional->id, 'is_active' => true];
            $this->assertRejected(['starts_at' => '2026-03-08T02:30', 'ends_at' => '2026-03-08T04:00'] + $data, 'data.starts_at');
            $this->assertRejected(['starts_at' => '2026-11-01T00:30', 'ends_at' => '2026-11-01T01:30'] + $data, 'data.ends_at');

            $block = app(SaveScheduleBlock::class)->handle([
                'starts_at' => '2026-11-01T00:30',
                'ends_at' => '2026-11-01T02:30',
            ] + $data);
            $this->assertSame('2026-11-01 04:30:00', $block->starts_at->toDateTimeString());
            $this->assertSame('2026-11-01 07:30:00', $block->ends_at->toDateTimeString());
        });
    }

    public function test_database_rejects_invalid_target_and_period_combinations(): void
    {
        [$professional, $branch] = $this->targets($this->tenant);
        [$foreignProfessional, $foreignBranch] = $this->targets($this->other);
        $data = [
            'tenant_id' => $this->tenant->id,
            'professional_id' => $professional->id,
            'branch_id' => $branch->id,
            'starts_at' => '2026-12-01 09:00:00',
            'ends_at' => '2026-12-01 10:00:00',
        ];

        foreach ([
            [['professional_id' => $foreignProfessional->id], '23503'],
            [['branch_id' => $foreignBranch->id], '23503'],
            [['professional_id' => null, 'branch_id' => null], '23514'],
            [['ends_at' => '2026-12-01 09:00:00'], '23514'],
        ] as [$overrides, $code]) {
            try {
                DB::transaction(fn () => DB::table('schedule_blocks')->insert(array_replace($data, $overrides)));
                self::fail('O PostgreSQL aceitou um bloqueio inválido.');
            } catch (QueryException $exception) {
                $this->assertSame($code, $exception->getCode());
            }
        }

        $this->assertDatabaseEmpty('schedule_blocks');
    }

    private function assertRejected(array $data, string $field): void
    {
        try {
            app(SaveScheduleBlock::class)->handle($data);
            self::fail("O bloqueio deveria ser rejeitado no campo {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function targets(Tenant $tenant): array
    {
        return app(TenantContext::class)->run($tenant, fn (): array => [
            Professional::query()->create(['name' => 'Profissional']),
            Branch::factory()->for($tenant)->create(),
        ]);
    }

    private function localPeriod(): array
    {
        return ['starts_at' => '2026-12-01T09:00', 'ends_at' => '2026-12-01T10:00', 'is_active' => true];
    }

    private function block(Tenant $tenant, string $reason): ScheduleBlock
    {
        [, $branch] = $this->targets($tenant);

        return app(TenantContext::class)->run($tenant, fn () => ScheduleBlock::query()->create([
            'branch_id' => $branch->id,
            'reason' => $reason,
            'starts_at' => '2026-12-01 09:00:00',
            'ends_at' => '2026-12-01 10:00:00',
        ]));
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/bloqueios'.$suffix;
    }
}
