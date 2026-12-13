<?php

namespace Tests\Feature\Filament;

use App\Enums\Role;
use App\Filament\Widgets\PlatformHealthOverview;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Monitoring\SchedulerHeartbeat;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function master(): User
    {
        return User::factory()->create()->assignRole(Role::Master->value);
    }

    public function test_alert_is_shown_when_heartbeat_is_older_than_five_minutes(): void
    {
        $this->travelTo(now()->subMinutes(6));
        app(SchedulerHeartbeat::class)->beat();
        $this->travelBack();

        $this->actingAs($this->master());

        Livewire::withoutLazyLoading()->test(PlatformHealthOverview::class)
            ->assertSee('Parado')
            ->assertSee('Última execução')
            ->assertDontSee('Funcionando');
    }

    public function test_alert_is_shown_when_no_heartbeat_was_ever_recorded(): void
    {
        $this->actingAs($this->master());

        Livewire::withoutLazyLoading()->test(PlatformHealthOverview::class)
            ->assertSee('Parado')
            ->assertSee('Nenhuma execução registrada');
    }

    public function test_recent_heartbeat_shows_scheduler_running(): void
    {
        $this->travelTo(now()->subMinutes(4));
        app(SchedulerHeartbeat::class)->beat();
        $this->travelBack();

        $this->actingAs($this->master());

        Livewire::withoutLazyLoading()->test(PlatformHealthOverview::class)
            ->assertSee('Funcionando')
            ->assertDontSee('Parado');
    }

    public function test_failed_jobs_are_counted_without_exposing_payload(): void
    {
        foreach (['cliente.sigiloso@example.com', 'outro.cliente@example.com'] as $email) {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => json_encode(['data' => ['email' => $email]]),
                'exception' => 'RuntimeException: falha ao enviar para '.$email,
                'failed_at' => now(),
            ]);
        }

        $this->actingAs($this->master());

        Livewire::withoutLazyLoading()->test(PlatformHealthOverview::class)
            ->assertSee('Jobs com falha')
            ->assertSeeInOrder(['Jobs com falha', '2', 'Verificar com queue:failed'])
            ->assertDontSee('cliente.sigiloso@example.com')
            ->assertDontSee('outro.cliente@example.com')
            ->assertDontSee('RuntimeException');
    }

    public function test_widget_is_visible_only_to_master(): void
    {
        $this->actingAs($this->master());
        $this->assertTrue(PlatformHealthOverview::canView());
        $this->get('/admin')->assertOk()->assertSee('Saúde da plataforma');

        $tenant = Tenant::factory()->create();
        $owner = User::factory()->forTenant($tenant)->create()->assignRole(Role::Owner->value);

        $this->actingAs($owner);
        $this->assertFalse(PlatformHealthOverview::canView());
        $this->get('/admin')->assertForbidden();
    }

    public function test_scheduler_records_heartbeat_and_prunes_failed_jobs(): void
    {
        $events = collect(app(Schedule::class)->events());

        $heartbeat = $events->first(fn (Event $event): bool => $event->description === 'scheduler:heartbeat');
        $this->assertInstanceOf(CallbackEvent::class, $heartbeat);
        $this->assertSame('* * * * *', $heartbeat->expression);

        $heartbeat->run($this->app);
        $this->assertNotNull(Cache::get(SchedulerHeartbeat::CACHE_KEY));
        $this->assertFalse(app(SchedulerHeartbeat::class)->isStale());

        $prune = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:prune-failed'));
        $this->assertNotNull($prune);
        $this->assertStringContainsString('--hours=168', $prune->command);
        $this->assertSame('0 0 * * *', $prune->expression);
    }
}
