<?php

namespace Tests\Feature\Filament;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\RescheduleAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AppointmentCalendarTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus', 'currency' => 'BRL']);
        $this->other = Tenant::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
    }

    public function test_staff_can_change_only_their_own_email_preference(): void
    {
        $user = $this->signIn(Role::Receptionist);
        $other = User::factory()->forTenant($this->other)->create();
        $this->assertFalse($user->refresh()->appointment_email_opt_in);
        $page = $this->get($this->url())->assertOk()->assertSee('Avisos por e-mail');

        foreach ([true, false] as $enabled) {
            $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', ['appointmentEmail'])->assertOk();
            $this->updateSnapshot($this->snapshot($modal), [
                'mountedActions.0.data.enabled' => $enabled,
            ], 'callMountedAction')->assertOk();

            $this->assertSame($enabled, $user->refresh()->appointment_email_opt_in);
            $this->assertFalse($other->refresh()->appointment_email_opt_in);
        }
    }

    public function test_local_week_and_day_exclude_other_tenants_and_respect_midnight_boundaries(): void
    {
        $this->signIn(Role::Barber);
        $local = $this->catalogue($this->tenant, 'Cliente Local');
        $nextDay = $this->catalogue($this->tenant, 'Cliente Terça');
        $foreign = $this->catalogue($this->other, 'Cliente Externo');
        $this->appointment($this->tenant, $local, '2026-12-07 03:45:00', '2026-12-07 04:15:00');
        $this->appointment($this->tenant, $nextDay, '2026-12-08 04:00:00', '2026-12-08 04:30:00');
        $this->appointment($this->other, $foreign, '2026-12-07 13:00:00', '2026-12-07 13:30:00');

        $page = $this->get($this->url())->assertOk()
            ->assertSee('07/12/2026')->assertSee('13/12/2026')
            ->assertSee('Cliente Local')->assertSee('00:15')->assertSee('Cliente Terça')
            ->assertDontSee('Cliente Externo')->assertDontSee('Novo agendamento');
        $response = $this->updatePage($page, AppointmentCalendar::class, [], 'setMode', ['day'])->assertOk();
        $html = $response->json('components.0.effects.html');
        $this->assertStringContainsString('Cliente Local', $html);
        $this->assertStringNotContainsString('Cliente Terça', $html);
        $this->assertStringNotContainsString('Cliente Externo', $html);

        $next = $this->updateSnapshot($this->snapshot($response), [], 'movePeriod', [1])->assertOk();
        $html = $next->json('components.0.effects.html');
        $this->assertStringContainsString('Cliente Terça', $html);
        $this->assertStringNotContainsString('Cliente Local', $html);
    }

    public function test_filters_apply_to_the_selected_period_and_reject_a_foreign_option(): void
    {
        $this->signIn(Role::Manager);
        $first = $this->catalogue($this->tenant, 'Cliente Selecionado');
        $second = $this->catalogue($this->tenant, 'Cliente Ignorado');
        $foreign = $this->catalogue($this->other, 'Cliente Externo');
        $this->appointment($this->tenant, $first, '2026-12-07 13:00:00', '2026-12-07 13:30:00', AppointmentStatus::Confirmed);
        $this->appointment($this->tenant, $second, '2026-12-07 13:00:00', '2026-12-07 13:30:00');

        $page = $this->get($this->url())->assertOk()->assertSee('Cliente Selecionado')->assertSee('Cliente Ignorado');
        $response = $this->updatePage($page, AppointmentCalendar::class, [
            'filters.branch_id' => $first['branch_id'],
            'filters.professional_id' => $first['professional_id'],
            'filters.status' => AppointmentStatus::Confirmed->value,
        ], 'applyFilters')->assertOk();
        $html = $response->json('components.0.effects.html');
        $this->assertStringContainsString('Cliente Selecionado', $html);
        $this->assertStringNotContainsString('Cliente Ignorado', $html);

        $response = $this->updateSnapshot($this->snapshot($response), [
            'filters.branch_id' => $foreign['branch_id'],
        ], 'applyFilters')->assertOk();
        $this->assertArrayHasKey('filters.branch_id', $this->errors($response));
    }

    public function test_permission_for_every_request_and_booking_action(): void
    {
        $this->signIn(Role::Barber);
        $page = $this->get($this->url())->assertOk();
        $this->get('/painel/'.$this->other->slug.'/agenda')->assertNotFound();

        $response = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', ['book'])->assertOk();
        $this->assertEmpty(json_decode($this->snapshot($response), true, flags: JSON_THROW_ON_ERROR)['data']['mountedActions'][0]);

        $user = $this->signIn(Role::Manager);
        $page = $this->get($this->url())->assertOk()->assertSee('Novo agendamento');
        $user->syncRoles([]);

        $this->updatePage($page, AppointmentCalendar::class, [], 'goToToday')->assertForbidden();
        $this->get($this->url())->assertForbidden();
    }

    public function test_manager_can_book_a_slot_from_the_calendar_modal(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente Reserva');
        $page = $this->get($this->url())->assertOk();
        $modal = $this->openBooking($page, $data);
        $html = implode('', $modal->json('components.0.effects.partials') ?? []).$modal->json('components.0.effects.html');
        $this->assertStringContainsString('09:00 -04:00', $html);

        $response = $this->updateSnapshot($this->snapshot($modal), [
            'mountedActions.0.data.customer_id' => $data['customer_id'],
            'mountedActions.0.data.starts_at' => '2026-12-07T13:00:00+00:00',
        ], 'callMountedAction')->assertOk();

        $this->assertSame([], $this->errors($response));
        $this->assertDatabaseHas('appointments', $data + [
            'tenant_id' => $this->tenant->id,
            'starts_at' => '2026-12-07 13:00:00',
            'ends_at' => '2026-12-07 13:30:00',
            'price' => '45.00',
        ]);
        $this->assertStringContainsString('Cliente Reserva', $response->json('components.0.effects.html'));
    }

    public function test_manager_gets_a_field_error_when_the_slot_is_taken_after_opening_the_modal(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente Reserva');
        $modal = $this->openBooking($this->get($this->url())->assertOk(), $data);
        $this->appointment($this->tenant, $data, '2026-12-07 13:00:00', '2026-12-07 13:30:00');

        $response = $this->updateSnapshot($this->snapshot($modal), [
            'mountedActions.0.data.customer_id' => $data['customer_id'],
            'mountedActions.0.data.starts_at' => '2026-12-07T13:00:00+00:00',
        ], 'callMountedAction')->assertOk();

        $this->assertArrayHasKey('mountedActions.0.data.starts_at', $this->errors($response));
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_pagination_keeps_the_calendar_period_and_does_not_show_foreign_records(): void
    {
        $this->signIn(Role::Barber);
        $first = $this->catalogue($this->tenant, 'Cliente Primeira Página');
        $last = $this->catalogue($this->tenant, 'Cliente Última Página');
        $foreign = $this->catalogue($this->other, 'Cliente Externo');
        for ($i = 0; $i < 70; $i++) {
            $this->appointment($this->tenant, $first, '2026-12-07 13:00:00', '2026-12-07 13:30:00', AppointmentStatus::Canceled);
        }

        $this->appointment($this->tenant, $last, '2026-12-07 14:00:00', '2026-12-07 14:30:00');
        $this->appointment($this->other, $foreign, '2026-12-07 14:00:00', '2026-12-07 14:30:00');

        $page = $this->get($this->url())->assertOk()
            ->assertSee('Cliente Primeira Página')->assertDontSee('Cliente Última Página');
        $next = $this->updatePage($page, AppointmentCalendar::class, [], 'nextPage')->assertOk();
        $html = $next->json('components.0.effects.html');

        $this->assertStringContainsString('07/12/2026', $html);
        $this->assertStringContainsString('Cliente Última Página', $html);
        $this->assertStringNotContainsString('Cliente Primeira Página', $html);
        $this->assertStringNotContainsString('Cliente Externo', $html);
    }

    public function test_manager_can_start_and_complete_an_appointment_from_the_calendar(): void
    {
        $actor = $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente Atendimento');
        $this->appointment($this->tenant, $data, '2026-12-07 13:00:00', '2026-12-07 13:30:00');
        $appointmentId = app(TenantContext::class)->run($this->tenant, fn () => Appointment::query()->where('customer_id', $data['customer_id'])->value('id'));

        $page = $this->get($this->url())->assertOk()->assertSee('Iniciar atendimento')->assertDontSee('Registrar ausência');
        $mount = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'transitionAppointment', ['appointment' => $appointmentId, 'status' => AppointmentStatus::InProgress->value],
        ])->assertOk();
        $response = $this->updateSnapshot($this->snapshot($mount), [], 'callMountedAction')->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $appointmentId, 'status' => AppointmentStatus::InProgress->value]);
        $this->assertStringContainsString('Concluir atendimento', $response->json('components.0.effects.html'));

        $mount = $this->updateSnapshot($this->snapshot($response), [], 'mountAction', [
            'transitionAppointment', ['appointment' => $appointmentId, 'status' => AppointmentStatus::Completed->value],
        ])->assertOk();
        $this->updateSnapshot($this->snapshot($mount), [], 'callMountedAction')->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $appointmentId, 'status' => AppointmentStatus::Completed->value]);
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointmentId,
            'actor_id' => $actor->id,
            'previous_status' => AppointmentStatus::InProgress->value,
            'new_status' => AppointmentStatus::Completed->value,
        ]);
    }

    public function test_workflow_cannot_be_mounted_for_a_foreign_appointment_or_by_a_viewer(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 13:00:00 UTC'));
        $local = $this->catalogue($this->tenant, 'Cliente Local');
        $foreign = $this->catalogue($this->other, 'Cliente Externo');
        $this->appointment($this->tenant, $local, '2026-12-07 13:00:00', '2026-12-07 13:30:00');
        $this->appointment($this->other, $foreign, '2026-12-07 13:00:00', '2026-12-07 13:30:00');
        $localId = app(TenantContext::class)->run($this->tenant, fn () => Appointment::query()->where('customer_id', $local['customer_id'])->value('id'));
        $foreignId = app(TenantContext::class)->run($this->other, fn () => Appointment::query()->where('customer_id', $foreign['customer_id'])->value('id'));

        $this->signIn(Role::Barber);
        $page = $this->get($this->url())->assertOk()->assertDontSee('Registrar ausência');
        $response = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'transitionAppointment', ['appointment' => $localId, 'status' => AppointmentStatus::NoShow->value],
        ])->assertOk();
        $this->assertEmpty(json_decode($this->snapshot($response), true, flags: JSON_THROW_ON_ERROR)['data']['mountedActions'][0]);

        $this->signIn(Role::Manager);
        $page = $this->get($this->url())->assertOk()->assertSee('Registrar ausência');
        $response = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'transitionAppointment', ['appointment' => $foreignId, 'status' => AppointmentStatus::NoShow->value],
        ])->assertOk();
        $this->assertEmpty(json_decode($this->snapshot($response), true, flags: JSON_THROW_ON_ERROR)['data']['mountedActions'][0]);
        $this->assertDatabaseEmpty('appointment_status_changes');

        $mount = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'transitionAppointment', ['appointment' => $localId, 'status' => AppointmentStatus::NoShow->value],
        ])->assertOk();
        $this->updateSnapshot($this->snapshot($mount), [], 'callMountedAction')->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $localId, 'status' => AppointmentStatus::NoShow->value]);
        $this->assertDatabaseHas('appointments', ['id' => $foreignId, 'status' => AppointmentStatus::Scheduled->value]);
    }

    public function test_manager_can_cancel_a_reservation_and_its_reason_is_recorded(): void
    {
        $actor = $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente Cancelamento');
        $appointment = $this->appointment($this->tenant, $data, '2026-12-07 13:00:00', '2026-12-07 13:30:00', AppointmentStatus::Confirmed);

        $page = $this->get($this->url())->assertOk()->assertSee('Cancelar agendamento');
        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'cancelAppointment', ['appointment' => $appointment->id],
        ])->assertOk();
        $attempt = $this->updateSnapshot($this->snapshot($modal), [], 'callMountedAction')->assertOk();
        $this->assertArrayHasKey('mountedActions.0.data.reason', $this->errors($attempt));
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::Confirmed->value]);

        $response = $this->updateSnapshot($this->snapshot($attempt), [
            'mountedActions.0.data.reason' => '  Pedido do cliente  ',
        ], 'callMountedAction')->assertOk();

        $this->assertSame([], $this->errors($response));
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::Canceled->value]);
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointment->id,
            'actor_id' => $actor->id,
            'previous_status' => AppointmentStatus::Confirmed->value,
            'new_status' => AppointmentStatus::Canceled->value,
            'reason' => 'Pedido do cliente',
        ]);
        $this->assertSame(0, app(TenantContext::class)->run($this->tenant, fn () => Appointment::query()->occupying()->count()));
    }

    public function test_manager_can_reschedule_an_overlapping_slot_without_changing_agreed_terms(): void
    {
        $actor = $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente Reagendamento');
        $appointment = $this->appointment($this->tenant, $data, '2026-12-07 13:00:00', '2026-12-07 13:30:00', AppointmentStatus::Confirmed);
        app(TenantContext::class)->run($this->tenant, fn () => Service::query()->whereKey($data['service_id'])
            ->update(['price' => '80.00', 'duration_minutes' => 60]));

        $page = $this->get($this->url())->assertOk()->assertSee('Reagendar');
        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'rescheduleAppointment', ['appointment' => $appointment->id],
        ])->assertOk();
        $response = $this->updateSnapshot($this->snapshot($modal), [
            'mountedActions.0.data.starts_at' => '2026-12-07T13:15:00+00:00',
        ], 'callMountedAction')->assertOk();

        $this->assertSame([], $this->errors($response));
        $this->assertDatabaseHas('appointments', $data + [
            'id' => $appointment->id,
            'status' => AppointmentStatus::Scheduled->value,
            'starts_at' => '2026-12-07 13:15:00',
            'ends_at' => '2026-12-07 13:45:00',
            'price' => '45.00',
            'currency' => 'BRL',
        ]);
        $this->assertDatabaseHas('appointment_reschedules', [
            'appointment_id' => $appointment->id,
            'actor_id' => $actor->id,
            'previous_status' => AppointmentStatus::Confirmed->value,
            'new_status' => AppointmentStatus::Scheduled->value,
            'previous_branch_id' => $data['branch_id'],
            'previous_professional_id' => $data['professional_id'],
            'previous_starts_at' => '2026-12-07 13:00:00',
            'previous_ends_at' => '2026-12-07 13:30:00',
            'starts_at' => '2026-12-07 13:15:00',
            'ends_at' => '2026-12-07 13:45:00',
        ]);
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_reschedule_keeps_original_reservation_when_target_is_taken(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente Reagendamento');
        $appointment = $this->appointment($this->tenant, $data, '2026-12-07 13:00:00', '2026-12-07 13:30:00');
        $page = $this->get($this->url())->assertOk();
        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'rescheduleAppointment', ['appointment' => $appointment->id],
        ])->assertOk();
        $this->appointment($this->tenant, $data, '2026-12-07 13:30:00', '2026-12-07 14:00:00');

        $response = $this->updateSnapshot($this->snapshot($modal), [
            'mountedActions.0.data.starts_at' => '2026-12-07T13:15:00+00:00',
        ], 'callMountedAction')->assertOk();

        $this->assertArrayHasKey('mountedActions.0.data.starts_at', $this->errors($response));
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'starts_at' => '2026-12-07 13:00:00',
            'ends_at' => '2026-12-07 13:30:00',
        ]);
        $this->assertDatabaseEmpty('appointment_reschedules');
    }

    public function test_reschedule_can_change_unit_and_professional_but_rejects_foreign_targets(): void
    {
        $this->signIn(Role::Manager);
        $original = $this->catalogue($this->tenant, 'Cliente Original');
        $destination = $this->catalogue($this->tenant, 'Cliente Outro');
        $foreign = $this->catalogue($this->other, 'Cliente Externo');
        $appointment = $this->appointment($this->tenant, $original, '2026-12-07 13:00:00', '2026-12-07 13:30:00');

        app(TenantContext::class)->run($this->tenant, function () use ($appointment, $destination, $foreign): void {
            $action = app(RescheduleAppointment::class);
            $newStart = CarbonImmutable::parse('2026-12-07 13:00:00 UTC');

            try {
                $action->handle($appointment, $foreign['branch_id'], $foreign['professional_id'], $newStart);
                self::fail('O reagendamento aceitou vínculos de outra empresa.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('starts_at', $exception->errors());
            }

            $updated = $action->handle($appointment, $destination['branch_id'], $destination['professional_id'], $newStart);
            $this->assertSame($destination['branch_id'], $updated->branch_id);
            $this->assertSame($destination['professional_id'], $updated->professional_id);
            $this->assertSame($appointment->customer_id, $updated->customer_id);
            $this->assertSame($appointment->service_id, $updated->service_id);
            $this->assertDatabaseHas('appointment_reschedules', [
                'appointment_id' => $appointment->id,
                'previous_professional_id' => $appointment->professional_id,
                'professional_id' => $destination['professional_id'],
                'previous_branch_id' => $appointment->branch_id,
                'branch_id' => $destination['branch_id'],
            ]);
        });
    }

    public function test_cancellation_and_reschedule_are_rejected_after_attendance_starts(): void
    {
        $this->signIn(Role::Manager);
        $data = $this->catalogue($this->tenant, 'Cliente em Atendimento');
        $appointment = $this->appointment($this->tenant, $data, '2026-12-07 13:00:00', '2026-12-07 13:30:00', AppointmentStatus::InProgress);

        $this->get($this->url())->assertOk()->assertDontSee('Reagendar')->assertDontSee('Cancelar agendamento');

        app(TenantContext::class)->run($this->tenant, function () use ($data, $appointment): void {
            foreach ([
                fn () => app(ChangeAppointmentStatus::class)->cancel($appointment, 'Pedido do cliente'),
                fn () => app(RescheduleAppointment::class)->handle(
                    $appointment, $data['branch_id'], $data['professional_id'], CarbonImmutable::parse('2026-12-07 13:15:00 UTC'),
                ),
            ] as $change) {
                try {
                    $change();
                    self::fail('A reserva em atendimento aceitou uma alteração.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('status', $exception->errors());
                }
            }
        });

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::InProgress->value]);
        $this->assertDatabaseEmpty('appointment_status_changes');
        $this->assertDatabaseEmpty('appointment_reschedules');
    }

    private function openBooking(TestResponse $page, array $data): TestResponse
    {
        $mounted = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', ['book'])->assertOk();
        $updated = $this->updateSnapshot($this->snapshot($mounted), [
            'mountedActions.0.data.branch_id' => $data['branch_id'],
            'mountedActions.0.data.service_id' => $data['service_id'],
        ])->assertOk();

        return $this->updateSnapshot($this->snapshot($updated), [
            'mountedActions.0.data.professional_id' => $data['professional_id'],
        ])->assertOk();
    }

    private function snapshot(TestResponse $response): string
    {
        return $response->json('components.0.snapshot');
    }

    private function errors(TestResponse $response): array
    {
        return json_decode($this->snapshot($response), true, flags: JSON_THROW_ON_ERROR)['memo']['errors'];
    }

    private function catalogue(Tenant $tenant, string $name): array
    {
        return app(TenantContext::class)->run($tenant, function () use ($tenant, $name): array {
            $branch = Branch::factory()->for($tenant)->create();
            $customer = Customer::query()->create(['name' => $name]);
            $professional = Professional::query()->create(['name' => 'Profissional '.$name]);
            $category = ServiceCategory::query()->firstOrCreate(['name' => 'Serviços']);
            $service = Service::query()->firstOrCreate(['name' => 'Corte'], [
                'service_category_id' => $category->id,
                'price' => '45.00',
                'duration_minutes' => 30,
            ]);
            $professional->services()->attach($service->id, ['tenant_id' => $tenant->id]);
            WorkSchedule::query()->create([
                'branch_id' => $branch->id,
                'professional_id' => $professional->id,
                'weekday' => 1,
                'starts_at' => '09:00',
                'ends_at' => '10:00',
                'is_active' => true,
            ]);

            return [
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
            ];
        });
    }

    private function appointment(Tenant $tenant, array $data, string $start, string $end, AppointmentStatus $status = AppointmentStatus::Scheduled): Appointment
    {
        return app(TenantContext::class)->run($tenant, fn () => Appointment::query()->create($data + [
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
            'price' => '45.00',
            'currency' => $tenant->currency,
        ]));
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function url(): string
    {
        return '/painel/'.$this->tenant->slug.'/agenda';
    }
}
