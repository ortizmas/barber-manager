<?php

namespace Tests\Feature\Filament;

use App\Actions\WorkSchedules\SaveWorkSchedule;
use App\Enums\Role;
use App\Filament\Company\Resources\WorkSchedules\Pages\CreateWorkSchedule;
use App\Filament\Company\Resources\WorkSchedules\Pages\EditWorkSchedule;
use App\Filament\Company\Resources\WorkSchedules\Pages\ListWorkSchedules;
use App\Models\Branch;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkSchedulePanelTest extends TestCase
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

    public function test_manager_can_create_edit_and_disable_a_weekly_shift(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->shiftData($this->tenant, 'Marina');
        $page = $this->get($this->url('/criar'))->assertOk()->assertSee('America/Manaus');
        unset($data['weekday']);
        $data['weekdays'] = [1];
        $updates = collect($data)->mapWithKeys(fn ($value, string $key): array => ['data.'.$key => $value])->all();

        $this->updatePage($page, CreateWorkSchedule::class, $updates + ['data.tenant_id' => $this->other->id], 'create')
            ->assertOk()->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);

        $schedule = $this->inTenant(fn () => WorkSchedule::query()->sole());
        $this->assertSame('09:00:00', $schedule->starts_at);
        $this->assertSame($this->tenant->id, $schedule->tenant_id);

        $page = $this->get($this->url('/'.$schedule->id.'/editar'))->assertOk();
        $this->updatePage($page, EditWorkSchedule::class, ['data.ends_at' => '11:30', 'data.is_active' => false], 'save')->assertOk();

        $this->assertDatabaseHas('work_schedules', [
            'id' => $schedule->id,
            'starts_at' => '09:00:00',
            'ends_at' => '11:30:00',
            'is_active' => false,
        ]);
    }

    public function test_creates_an_entire_week_and_only_weekdays_in_a_specific_month(): void
    {
        $this->signIn(Role::Manager);
        $week = $this->shiftData($this->tenant, 'Profissional semanal');
        $month = $this->shiftData($this->tenant, 'Profissional mensal');
        foreach ([[$week, 'week', range(1, 7)], [$month, 'month', range(1, 5)]] as [$data, $period, $days]) {
            unset($data['weekday']);
            $data += ['period' => $period, 'reference_date' => '2026-12-02', 'weekdays' => $days];
            $page = $this->get($this->url('/criar'))->assertOk()->assertSee('Segunda a sexta')->assertSee('Todos os dias');
            $updates = collect($data)->mapWithKeys(fn ($value, string $key): array => ['data.'.$key => $value])->all();
            $this->updatePage($page, CreateWorkSchedule::class, $updates, 'create')->assertOk()
                ->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
        }

        $this->assertDatabaseCount('work_schedules', 30);
        $this->assertDatabaseHas('work_schedules', ['professional_id' => $week['professional_id'], 'work_date' => '2026-11-30']);
        $this->assertDatabaseHas('work_schedules', ['professional_id' => $week['professional_id'], 'work_date' => '2026-12-06']);
        $this->assertDatabaseMissing('work_schedules', ['professional_id' => $month['professional_id'], 'work_date' => '2026-12-05']);
        $this->assertDatabaseMissing('work_schedules', ['professional_id' => $month['professional_id'], 'work_date' => '2027-01-01']);
    }

    public function test_aborts_the_batch_if_any_selected_day_has_an_overlap(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->shiftData($this->tenant);
        $this->inTenant(function () use ($data): void {
            app(SaveWorkSchedule::class)->handle(array_replace($data, ['weekday' => 2]));
            try {
                app(SaveWorkSchedule::class)->createBatch($data + [
                    'period' => 'week', 'reference_date' => '2026-12-02', 'weekdays' => [1, 2, 3],
                ]);
                $this->fail('A escala sobreposta deveria ter sido recusada.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('data.starts_at', $error->errors());
            }

            $this->assertSame(1, WorkSchedule::query()->count());
        });
    }

    public function test_schedule_list_and_permissions_are_scoped_on_get_and_livewire(): void
    {
        $local = $this->schedule($this->tenant, 'Pessoa Local');
        $foreign = $this->schedule($this->other, 'Pessoa Externa');
        $this->signIn(Role::Barber);

        $page = $this->get($this->url())->assertOk()->assertSee('Pessoa Local')->assertDontSee('Pessoa Externa');
        $this->updatePage($page, ListWorkSchedules::class, ['tableSearch' => 'Pessoa'])->assertOk()
            ->assertSee('Pessoa Local')->assertDontSee('Pessoa Externa');

        $this->get($this->url('/criar'))->assertForbidden();
        $this->get($this->url('/'.$local->id.'/editar'))->assertForbidden();

        $manager = $this->signIn(Role::Manager);
        $this->get($this->url('/'.$foreign->id.'/editar'))->assertNotFound();
        $this->get('/painel/'.$this->other->slug.'/horarios-de-trabalho')->assertNotFound();

        $editPage = $this->get($this->url('/'.$local->id.'/editar'))->assertOk();
        $manager->syncRoles([]);
        $this->updatePage($editPage, EditWorkSchedule::class, ['data.is_active' => false], 'save')->assertForbidden();
        $this->assertDatabaseHas('work_schedules', ['id' => $local->id, 'is_active' => true]);
    }

    public function test_adjacent_shifts_are_allowed_but_overlap_and_conflicting_reactivation_are_rejected(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->shiftData($this->tenant);
        $otherBranch = Branch::factory()->for($this->tenant)->create();

        $this->inTenant(function () use ($data, $otherBranch): void {
            $action = app(SaveWorkSchedule::class);
            $first = $action->handle($data);
            $second = $action->handle(array_replace($data, [
                'branch_id' => $otherBranch->id,
                'starts_at' => '12:00',
                'ends_at' => '15:00',
            ]));
            $overlap = array_replace($data, [
                'branch_id' => $otherBranch->id,
                'starts_at' => '11:59',
                'ends_at' => '12:30',
            ]);

            $this->assertRejected($overlap, 'data.starts_at');
            $inactive = $action->handle(array_replace($overlap, ['is_active' => false]));
            $this->assertRejected($overlap, 'data.starts_at', $inactive);

            $action->handle(array_replace($data, ['is_active' => false]), $first);
            $action->handle([
                ...$data,
                'branch_id' => $otherBranch->id,
                'starts_at' => '12:00',
                'ends_at' => '15:30',
            ], $second);
            $active = $action->handle(array_replace($overlap, ['ends_at' => '12:00']), $inactive);

            $this->assertTrue($active->is_active);
            $this->assertDatabaseCount('work_schedules', 3);
        });
    }

    public function test_backend_rejects_invalid_intervals_and_foreign_relationship_ids(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->shiftData($this->tenant);
        $foreign = $this->shiftData($this->other);

        $this->inTenant(function () use ($data, $foreign): void {
            $this->assertRejected(array_replace($data, ['ends_at' => '08:59']), 'data.ends_at');
            $this->assertRejected(array_replace($data, ['ends_at' => '09:00']), 'data.ends_at');
            $this->assertRejected(array_replace($data, ['ends_at' => '25:00']), 'data.ends_at');
            $this->assertRejected(array_replace($data, ['weekday' => 8]), 'data.weekday');
            $this->assertRejected(array_replace($data, ['professional_id' => $foreign['professional_id']]), 'data.professional_id');
            $this->assertRejected(array_replace($data, ['branch_id' => $foreign['branch_id']]), 'data.branch_id');
        });

        $this->assertDatabaseEmpty('work_schedules');
        $this->expectException(AuthorizationException::class);
        app(SaveWorkSchedule::class)->handle($data);
    }

    public function test_removed_unit_stays_visible_and_its_shift_can_be_disabled(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->shiftData($this->tenant);

        $schedule = $this->inTenant(function () use ($data): WorkSchedule {
            $schedule = app(SaveWorkSchedule::class)->handle($data);
            Branch::query()->findOrFail($data['branch_id'])->delete();

            return $schedule;
        });

        $page = $this->get($this->url('/'.$schedule->id.'/editar'))->assertOk()->assertSee('(removida)');
        $this->updatePage($page, EditWorkSchedule::class, ['data.is_active' => false], 'save')->assertOk();
        $this->assertDatabaseHas('work_schedules', ['id' => $schedule->id, 'is_active' => false]);
        $this->inTenant(fn () => $this->assertRejected($data, 'data.branch_id', $schedule));
    }

    public function test_database_rejects_foreign_relationships_and_invalid_intervals(): void
    {
        $local = $this->shiftData($this->tenant) + ['tenant_id' => $this->tenant->id];
        $foreign = $this->shiftData($this->other);

        foreach ([
            [['professional_id' => $foreign['professional_id']], '23503'],
            [['branch_id' => $foreign['branch_id']], '23503'],
            [['ends_at' => '08:00'], '23514'],
            [['weekday' => 0], '23514'],
        ] as [$overrides, $code]) {
            try {
                DB::transaction(fn () => DB::table('work_schedules')->insert(array_replace($local, $overrides)));
                self::fail('O PostgreSQL aceitou um turno inválido.');
            } catch (QueryException $exception) {
                $this->assertSame($code, $exception->getCode());
            }
        }

        $this->assertDatabaseEmpty('work_schedules');
    }

    private function assertRejected(array $data, string $field, ?WorkSchedule $schedule = null): void
    {
        try {
            app(SaveWorkSchedule::class)->handle($data, $schedule);
            self::fail("O turno deveria ser rejeitado no campo {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function shiftData(Tenant $tenant, string $name = 'Profissional'): array
    {
        return app(TenantContext::class)->run($tenant, fn (): array => [
            'professional_id' => Professional::query()->create(['name' => $name])->id,
            'branch_id' => Branch::factory()->for($tenant)->create()->id,
            'weekday' => 1,
            'starts_at' => '09:00',
            'ends_at' => '12:00',
            'is_active' => true,
        ]);
    }

    private function schedule(Tenant $tenant, string $name): WorkSchedule
    {
        $data = $this->shiftData($tenant, $name);

        return app(TenantContext::class)->run($tenant, fn () => WorkSchedule::query()->create($data));
    }

    private function inTenant(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }

    private function url(string $suffix = ''): string
    {
        return '/painel/'.$this->tenant->slug.'/horarios-de-trabalho'.$suffix;
    }
}
