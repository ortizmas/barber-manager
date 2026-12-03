<?php

namespace Tests\Feature\Availability;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Professional;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\FindAvailableSlots;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FindAvailableSlotsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $this->other = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
    }

    public function test_combines_adjacent_shifts_and_keeps_gaps_and_service_duration(): void
    {
        $this->signIn(Role::Barber);

        $this->inTenant(function (): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant, 45);
            $this->shift($branch, $professional, '09:00', '09:30');
            $this->shift($branch, $professional, '09:30', '10:00');
            $this->shift($branch, $professional, '10:01', '10:30');
            $this->shift($branch, $professional, '10:30', '12:00', active: false);
            $this->shift($branch, $professional, '08:00', '09:00', weekday: 2);

            $slots = app(FindAvailableSlots::class)->handle($branch->id, $service->id, '2026-12-07');
            $this->assertSame(['13:00', '13:15'], $this->times($slots));
            $this->assertSame(['13:45', '14:00'], array_map(fn (array $slot): string => $slot['ends_at']->format('H:i'), $slots));
            $this->assertSame($professional->id, $slots[0]['professional_id']);
            $this->assertSame('UTC', $slots[0]['starts_at']->timezoneName);
        });
    }

    public function test_specific_shift_is_visible_only_on_its_local_date(): void
    {
        $this->signIn(Role::Barber);

        $this->inTenant(function (): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant);
            $this->shift($branch, $professional, '09:00', '10:00');
            WorkSchedule::query()->sole()->forceFill(['work_date' => '2026-12-07'])->saveOrFail();

            $engine = app(FindAvailableSlots::class);
            $this->assertNotEmpty($engine->handle($branch->id, $service->id, '2026-12-07'));
            $this->assertSame([], $engine->handle($branch->id, $service->id, '2026-12-14'));
        });
    }

    public function test_applies_all_relevant_block_scopes_across_dates_and_accepts_touching_boundaries(): void
    {
        $this->signIn(Role::Manager);

        $this->inTenant(function (): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant);
            $otherBranch = Branch::factory()->for($this->tenant)->create();
            $otherProfessional = Professional::query()->create(['name' => 'Outro']);
            $this->shift($branch, $professional, '08:00', '12:00');
            $common = ['starts_at' => '2026-12-07 12:00:00', 'ends_at' => '2026-12-07 16:00:00'];

            ScheduleBlock::query()->create([
                'branch_id' => $branch->id,
                'starts_at' => '2026-12-06 20:00:00',
                'ends_at' => '2026-12-07 12:30:00',
            ]);
            ScheduleBlock::query()->create([
                'professional_id' => $professional->id,
                'starts_at' => '2026-12-07 13:00:00',
                'ends_at' => '2026-12-07 13:30:00',
            ]);
            ScheduleBlock::query()->create([
                'branch_id' => $branch->id,
                'professional_id' => $professional->id,
                'starts_at' => '2026-12-07 13:15:00',
                'ends_at' => '2026-12-07 14:00:00',
            ]);
            ScheduleBlock::query()->create(['branch_id' => $otherBranch->id, 'professional_id' => $professional->id] + $common);
            ScheduleBlock::query()->create(['branch_id' => $branch->id, 'professional_id' => $otherProfessional->id] + $common);
            ScheduleBlock::query()->create(['branch_id' => $branch->id, 'is_active' => false] + $common);
            ScheduleBlock::query()->create([
                'branch_id' => $branch->id,
                'starts_at' => '2026-12-07 15:00:00',
                'ends_at' => '2026-12-08 14:00:00',
            ]);

            $slots = app(FindAvailableSlots::class)->handle($branch->id, $service->id, '2026-12-07', $professional->id);
            $this->assertSame(['12:30', '14:00', '14:15', '14:30'], $this->times($slots));
        });
    }

    public function test_professional_must_be_active_linked_and_scheduled_in_the_requested_unit(): void
    {
        $this->signIn(Role::Manager);

        $this->inTenant(function (): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant);
            $otherBranch = Branch::factory()->for($this->tenant)->create();
            $second = Professional::query()->create(['name' => 'Segundo']);
            $inactive = Professional::query()->create(['name' => 'Inativo', 'is_active' => false]);
            $unlinked = Professional::query()->create(['name' => 'Sem vínculo']);
            $elsewhere = Professional::query()->create(['name' => 'Outra unidade']);
            $service->professionals()->attach([$second->id, $inactive->id, $elsewhere->id], ['tenant_id' => $this->tenant->id]);

            foreach ([$professional, $second, $inactive, $unlinked] as $worker) {
                $this->shift($branch, $worker, '09:00', '09:30');
            }
            $this->shift($otherBranch, $elsewhere, '09:00', '09:30');

            $engine = app(FindAvailableSlots::class);
            $this->assertSame([$professional->id, $second->id], array_column(
                $engine->handle($branch->id, $service->id, '2026-12-07'),
                'professional_id',
            ));
            $this->assertSame([$second->id], array_column(
                $engine->handle($branch->id, $service->id, '2026-12-07', $second->id),
                'professional_id',
            ));

            $service->update(['is_active' => false]);
            $this->assertSame([], $engine->handle($branch->id, $service->id, '2026-12-07'));
            $service->update(['is_active' => true]);
            $branch->update(['is_active' => false]);
            $this->assertSame([], $engine->handle($branch->id, $service->id, '2026-12-07'));
            $branch->update(['is_active' => true]);
            $branch->delete();
            $this->assertSame([], $engine->handle($branch->id, $service->id, '2026-12-07'));
        });
    }

    public function test_ignores_elapsed_slots_without_shifting_the_start_grid(): void
    {
        $this->signIn(Role::Manager);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 13:03:00 UTC'));

        $this->inTenant(function (): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant);
            $this->shift($branch, $professional, '08:50', '10:20');

            $this->assertSame(['13:05', '13:20', '13:35', '13:50'], $this->times(
                app(FindAvailableSlots::class)->handle($branch->id, $service->id, '2026-12-07')
            ));
        });
    }

    public function test_uses_elapsed_minutes_during_clock_changes_and_ignores_ambiguous_shift_limits(): void
    {
        $this->signIn(Role::Manager);
        $this->tenant->update(['timezone' => 'America/New_York']);
        $this->travelTo(CarbonImmutable::parse('2026-03-07 00:00:00 UTC'));

        $this->inTenant(function (): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant, 60);
            $this->shift($branch, $professional, '01:30', '03:30', weekday: 7);
            $this->shift($branch, $professional, '04:00', '04:30', weekday: 7);

            $engine = app(FindAvailableSlots::class);
            $slots = $engine->handle($branch->id, $service->id, '2026-03-08');
            $this->assertSame(['06:30'], $this->times($slots));
            $this->assertSame('07:30', $slots[0]['ends_at']->format('H:i'));

            WorkSchedule::query()->where('starts_at', '01:30')->update(['ends_at' => '01:45']);
            $this->assertSame([], $engine->handle($branch->id, $service->id, '2026-11-01'));
        });
    }

    public function test_foreign_catalogue_and_blocks_do_not_affect_the_current_company(): void
    {
        $this->signIn(Role::Manager);
        [$foreignBranch, $foreignService, $foreignProfessional] = app(TenantContext::class)->run($this->other, function (): array {
            [$branch, $service, $professional] = $this->catalogue($this->other);
            $this->shift($branch, $professional, '08:00', '10:00');
            ScheduleBlock::query()->create([
                'branch_id' => $branch->id,
                'starts_at' => '2026-12-07 12:00:00',
                'ends_at' => '2026-12-07 15:00:00',
            ]);

            return [$branch, $service, $professional];
        });

        $this->inTenant(function () use ($foreignBranch, $foreignService, $foreignProfessional): void {
            [$branch, $service, $professional] = $this->catalogue($this->tenant);
            $this->shift($branch, $professional, '08:00', '08:30');

            $engine = app(FindAvailableSlots::class);
            $this->assertSame(['12:00'], $this->times($engine->handle($branch->id, $service->id, '2026-12-07')));
            $this->assertSame([], $engine->handle($foreignBranch->id, $service->id, '2026-12-07'));
            $this->assertSame([], $engine->handle($branch->id, $foreignService->id, '2026-12-07'));
            $this->assertSame([], $engine->handle($branch->id, $service->id, '2026-12-07', $foreignProfessional->id));
        });
    }

    public function test_requires_schedule_read_permission(): void
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $this->actingAs($user);

        $this->expectException(AuthorizationException::class);
        $this->inTenant(fn () => app(FindAvailableSlots::class)->handle(1, 1, '2026-12-07'));
    }

    public function test_requires_tenant_context(): void
    {
        $this->signIn(Role::Manager);

        $this->expectException(AuthorizationException::class);
        app(FindAvailableSlots::class)->handle(1, 1, '2026-12-07');
    }

    public function test_requires_a_valid_local_date(): void
    {
        $this->signIn(Role::Manager);

        $this->expectException(ValidationException::class);
        $this->inTenant(fn () => app(FindAvailableSlots::class)->handle(1, 1, '2026-02-30'));
    }

    private function catalogue(Tenant $tenant, int $duration = 30): array
    {
        $branch = Branch::factory()->for($tenant)->create();
        $professional = Professional::query()->create(['name' => 'Profissional']);
        $category = ServiceCategory::query()->create(['name' => 'Categoria']);
        $service = Service::query()->create([
            'name' => 'Serviço',
            'service_category_id' => $category->id,
            'price' => '20.00',
            'duration_minutes' => $duration,
        ]);
        $professional->services()->attach($service->id, ['tenant_id' => $tenant->id]);

        return [$branch, $service, $professional];
    }

    private function shift(Branch $branch, Professional $professional, string $start, string $end, int $weekday = 1, bool $active = true): void
    {
        WorkSchedule::query()->create([
            'branch_id' => $branch->id,
            'professional_id' => $professional->id,
            'weekday' => $weekday,
            'starts_at' => $start,
            'ends_at' => $end,
            'is_active' => $active,
        ]);
    }

    private function times(array $slots): array
    {
        return array_map(fn (array $slot): string => $slot['starts_at']->format('H:i'), $slots);
    }

    private function signIn(Role $role): void
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);
    }

    private function inTenant(\Closure $callback): mixed
    {
        return app(TenantContext::class)->run($this->tenant, $callback);
    }
}
