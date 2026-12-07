<?php

namespace Tests\Feature\Appointments;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\IssueAppointmentConfirmation;
use App\Actions\Appointments\RescheduleAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Filament\Company\Pages\AppointmentCalendar;
use App\Jobs\SendAppointmentEmail;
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
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Filament\UpdatesLivewirePage;
use Tests\TestCase;

class AppointmentConfirmationTest extends TestCase
{
    use RefreshDatabase;
    use UpdatesLivewirePage;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
    }

    public function test_operator_can_confirm_a_reservation_from_the_calendar(): void
    {
        $actor = $this->signIn(Role::Receptionist);
        $appointment = $this->appointment($this->tenant);
        $page = $this->get($this->calendarUrl())->assertOk()->assertSee('Confirmar')->assertSee('Gerar link');
        $mounted = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'transitionAppointment', ['appointment' => $appointment->id, 'status' => AppointmentStatus::Confirmed->value],
        ])->assertOk();

        $this->updateSnapshot($mounted->json('components.0.snapshot'), [], 'callMountedAction')
            ->assertOk()->assertSee('Confirmado');
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::Confirmed->value]);
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointment->id,
            'actor_id' => $actor->id,
            'previous_status' => AppointmentStatus::Scheduled->value,
            'new_status' => AppointmentStatus::Confirmed->value,
        ]);
    }

    public function test_confirmation_link_generated_in_the_calendar_requires_post_and_is_idempotent(): void
    {
        Queue::fake([SendAppointmentEmail::class]);
        $manager = $this->signIn(Role::Manager);
        $manager->appointment_email_opt_in = true;
        $manager->saveOrFail();
        $appointment = $this->appointment($this->tenant);
        $page = $this->get($this->calendarUrl())->assertOk();
        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'confirmationLink', ['appointment' => $appointment->id],
        ])->assertOk();
        $state = json_decode($modal->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $link = $state['data']['mountedActions'][0][0][0]['data'][0]['link'];
        $token = basename($link);

        $this->assertSame(48, strlen($token));
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'confirmation_token_hash' => hash('sha256', $token),
            'confirmation_expires_at' => '2026-12-07 13:00:00',
        ]);
        $record = app(TenantContext::class)->run($this->tenant, fn () => Appointment::query()->findOrFail($appointment->id));
        $this->assertArrayNotHasKey('confirmation_token_hash', $record->toArray());

        $this->app['auth']->forgetGuards();
        $this->assertGuest();

        $this->get($link)->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Confirmar agendamento')
            ->assertSee('07/12/2026 09:00')
            ->assertDontSee('Cliente Confidencial')
            ->assertDontSee('11999990000');
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::Scheduled->value]);

        $this->post($link)->assertRedirect($link);
        $this->get($link)->assertOk()->assertSee('Agendamento confirmado.');
        $this->post($link)->assertRedirect($link);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => AppointmentStatus::Confirmed->value]);
        $this->assertDatabaseHas('appointment_status_changes', [
            'appointment_id' => $appointment->id,
            'actor_id' => null,
            'previous_status' => AppointmentStatus::Scheduled->value,
            'new_status' => AppointmentStatus::Confirmed->value,
        ]);
        $this->assertDatabaseCount('appointment_status_changes', 1);
        $notice = $manager->notifications()->sole();
        $this->assertSame('Agendamento confirmado pelo cliente', $notice->data['title']);
        Queue::assertPushed(SendAppointmentEmail::class, fn (SendAppointmentEmail $job): bool => $job->userId === $manager->id
            && $job->title === 'Agendamento confirmado pelo cliente');
        Queue::assertPushed(SendAppointmentEmail::class, 1);
        $this->assertStringNotContainsString($token, json_encode($notice->data));
        $this->assertFalse(app(TenantContext::class)->has());
    }

    public function test_whatsapp_confirmation_link_requires_consent_and_is_scoped_to_the_appointment(): void
    {
        $this->signIn(Role::Receptionist);
        $appointment = $this->appointment($this->tenant);
        $foreign = $this->appointment(Tenant::factory()->create());
        $context = app(TenantContext::class);
        $context->run($this->tenant, fn () => $appointment->forceFill([
            'public_booking_confirmation_due_at' => '2026-12-07 12:30:00',
        ])->saveOrFail());
        $page = $this->get($this->calendarUrl())->assertOk()
            ->assertSee('Aguardando confirmação')
            ->assertSee('07/12/2026 08:30:00');
        $open = fn (Appointment $record) => $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'confirmationLink', ['appointment' => $record->id],
        ])->assertOk();

        $open($appointment)->assertDontSee('Abrir no WhatsApp');
        $open($foreign)->assertDontSee('Abrir no WhatsApp');
        $context->run($this->tenant, fn () => Customer::query()->findOrFail($appointment->customer_id)
            ->forceFill(['whatsapp_consented_at' => now()])->saveOrFail());

        $modal = $open($appointment)->assertSee('Abrir no WhatsApp');
        $snapshot = $modal->json('components.0.snapshot');
        $html = implode('', $modal->json('components.0.effects.partials') ?? []).($modal->json('components.0.effects.html') ?? '');
        preg_match('~href="(https://wa\.me/[^"]+)"~', $html, $match);
        $this->assertNotEmpty($match, 'O modal deve conter um link para wa.me.');
        $url = html_entity_decode($match[1]);
        $this->assertSame('/5511999990000', parse_url($url, PHP_URL_PATH));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('07/12/2026 às 09:00', $query['text']);
        $this->assertStringContainsString('O link é válido até 07/12/2026 08:30:00', $query['text']);
        $this->assertStringNotContainsString('Cliente Confidencial', $query['text']);
        $state = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringContainsString($state['data']['mountedActions'][0][0][0]['data'][0]['link'], $query['text']);

        $this->updateSnapshot($snapshot, ['mountedActions.0.data.link' => 'https://example.test/invalid'])
            ->assertOk()->assertDontSee('Abrir no WhatsApp');
    }

    public function test_link_rotation_expiry_and_foreign_company_are_rejected(): void
    {
        $this->signIn(Role::Manager);
        $appointment = $this->appointment($this->tenant, '2026-12-11 13:00:00');
        $oldLink = $this->issue($appointment);
        $link = $this->issue($appointment);
        $this->get($oldLink)->assertNotFound();
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'confirmation_expires_at' => '2026-12-09 12:00:00',
        ]);

        $foreign = Tenant::factory()->create();
        $this->get(route('appointment-confirmation.show', [
            'tenant' => $foreign, 'appointment' => $appointment->id, 'token' => basename($link),
        ]))->assertNotFound();

        $token = basename($link);
        $tampered = substr($token, 0, -1).(str_ends_with($token, 'A') ? 'B' : 'A');
        $this->post(str_replace($token, $tampered, $link))->assertNotFound();

        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00:00 UTC'));
        $this->get($link)->assertNotFound();
        $this->post($link)->assertNotFound();
        $this->assertDatabaseEmpty('appointment_status_changes');
    }

    public function test_public_reservation_link_expires_at_the_configured_deadline(): void
    {
        $this->signIn(Role::Manager);
        $appointment = $this->appointment($this->tenant);
        $deadline = CarbonImmutable::parse('2026-12-07 12:30:00 UTC');
        app(TenantContext::class)->run($this->tenant, fn () => $appointment
            ->forceFill(['public_booking_confirmation_due_at' => $deadline])->saveOrFail());
        $link = $this->issue($appointment);
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'confirmation_expires_at' => '2026-12-07 12:30:00',
        ]);
        $this->get($link)->assertOk();
        $this->assertDatabaseEmpty('appointment_status_changes');

        $this->travelTo($deadline);
        $this->get($this->calendarUrl())->assertOk()
            ->assertSee('Prazo de confirmação vencido')
            ->assertDontSee('Gerar link');
        $this->get($link)->assertNotFound();
        $this->post($link)->assertNotFound();
        $this->assertDatabaseEmpty('appointment_status_changes');
    }

    public function test_scheduler_records_expiration_once_and_keeps_confirmed_and_future_reservations(): void
    {
        $this->signIn(Role::Manager);
        $other = Tenant::factory()->create();
        $expired = $this->appointment($this->tenant);
        $foreign = $this->appointment($other);
        $confirmed = $this->appointment($this->tenant);
        $pending = $this->appointment($this->tenant);
        $legacy = $this->appointment($this->tenant);
        $context = app(TenantContext::class);
        foreach ([[$this->tenant, $expired], [$other, $foreign]] as [$tenant, $record]) {
            $context->run($tenant, fn () => $record->forceFill([
                'public_booking_confirmation_due_at' => now(),
                'confirmation_token_hash' => hash('sha256', 'expired'),
                'confirmation_expires_at' => now(),
            ])->saveOrFail());
        }

        $context->run($this->tenant, function () use ($confirmed, $pending): void {
            $confirmed->forceFill(['status' => AppointmentStatus::Confirmed, 'public_booking_confirmation_due_at' => now()])->saveOrFail();
            $pending->forceFill(['public_booking_confirmation_due_at' => now()->addMinute()])->saveOrFail();
        });

        $this->artisan('appointments:expire-reservations')->expectsOutput('Reservas expiradas: 2')->assertSuccessful();
        $this->artisan('appointments:expire-reservations')->expectsOutput('Reservas expiradas: 0')->assertSuccessful();
        foreach ([$expired, $foreign] as $record) {
            $this->assertDatabaseHas('appointments', [
                'id' => $record->id, 'status' => 'expired', 'confirmation_token_hash' => null, 'confirmation_expires_at' => null,
            ]);
            $this->assertDatabaseHas('appointment_status_changes', [
                'appointment_id' => $record->id, 'tenant_id' => $record->tenant_id, 'actor_id' => null, 'new_status' => 'expired',
            ]);
        }
        $this->assertDatabaseCount('appointment_status_changes', 2);
        $this->assertDatabaseHas('appointments', ['id' => $confirmed->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('appointments', ['id' => $pending->id, 'status' => 'scheduled']);
        $this->assertDatabaseHas('appointments', ['id' => $legacy->id, 'status' => 'scheduled']);
        $this->assertFalse($context->has());
    }

    public function test_rescheduling_invalidates_the_previous_confirmation_link(): void
    {
        $this->signIn(Role::Manager);
        $appointment = $this->appointment($this->tenant);
        $deadline = CarbonImmutable::parse('2026-12-07 12:30:00 UTC');
        app(TenantContext::class)->run($this->tenant, fn () => $appointment
            ->forceFill(['public_booking_confirmation_due_at' => $deadline])->saveOrFail());
        $link = $this->issue($appointment);
        $this->post($link)->assertRedirect($link);
        $this->travelTo($deadline);

        $context = app(TenantContext::class);
        $context->run($this->tenant, function () use ($appointment): void {
            $appointment->forceFill(['reminder_request_id' => Str::uuid()->toString(), 'reminder_sent_at' => now()])->saveOrFail();
            WorkSchedule::query()->create([
                'branch_id' => $appointment->branch_id,
                'professional_id' => $appointment->professional_id,
                'weekday' => 1,
                'starts_at' => '09:00',
                'ends_at' => '11:00',
                'is_active' => true,
            ]);

            app(RescheduleAppointment::class)->handle(
                $appointment, $appointment->branch_id, $appointment->professional_id, CarbonImmutable::parse('2026-12-07 13:15:00 UTC'),
            );
        });

        $this->get($link)->assertNotFound();
        $this->post($link)->assertNotFound();
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'status' => AppointmentStatus::Scheduled->value,
            'public_booking_confirmation_due_at' => null,
            'confirmation_token_hash' => null,
            'confirmation_expires_at' => null,
            'reminder_request_id' => null,
            'reminder_sent_at' => null,
        ]);
    }

    public function test_read_only_staff_cannot_generate_a_link_and_csrf_is_required_for_confirmation(): void
    {
        $this->signIn(Role::Barber);
        $appointment = $this->appointment($this->tenant);

        $page = $this->get($this->calendarUrl())->assertOk()->assertDontSee('Gerar link');
        $modal = $this->updatePage($page, AppointmentCalendar::class, [], 'mountAction', [
            'confirmationLink', ['appointment' => $appointment->id],
        ])->assertOk();
        $state = json_decode($modal->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEmpty($state['data']['mountedActions'][0]);

        $this->signIn(Role::Manager);
        $link = $this->issue($appointment);
        $this->app->instance('env', 'local');

        try {
            $this->post($link)->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->tenant->update(['status' => TenantStatus::Suspended]);
        $this->get($link)->assertNotFound();
        $this->assertDatabaseEmpty('appointment_status_changes');
    }

    public function test_canceling_a_reservation_or_reaching_its_start_prevents_confirmation(): void
    {
        $this->signIn(Role::Manager);
        $canceled = $this->appointment($this->tenant);
        $link = $this->issue($canceled);
        $context = app(TenantContext::class);
        $context->run($this->tenant, fn () => app(ChangeAppointmentStatus::class)->cancel($canceled, 'Pedido do cliente'));
        $this->get($link)->assertNotFound();
        $this->post($link)->assertNotFound();

        $due = $this->appointment($this->tenant, '2026-12-07 14:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00 UTC'));

        try {
            $context->run($this->tenant, fn () => app(ChangeAppointmentStatus::class)->handle($due, AppointmentStatus::Confirmed));
            self::fail('A confirmação foi aceita após o início do agendamento.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertDatabaseHas('appointments', ['id' => $due->id, 'status' => AppointmentStatus::Scheduled->value]);
        $this->assertDatabaseCount('appointment_status_changes', 1);
    }

    private function issue(Appointment $appointment): string
    {
        return app(TenantContext::class)->run($this->tenant, fn () => app(IssueAppointmentConfirmation::class)->handle($appointment));
    }

    private function calendarUrl(): string
    {
        return '/painel/'.$this->tenant->slug.'/agenda';
    }

    private function signIn(Role $role): User
    {
        $user = User::factory()->forTenant($this->tenant)->create();
        $user->assignRole($role->value);
        $this->actingAs($user);

        return $user;
    }

    private function appointment(Tenant $tenant, string $start = '2026-12-07 13:00:00'): Appointment
    {
        return app(TenantContext::class)->run($tenant, function () use ($tenant, $start): Appointment {
            $branch = Branch::factory()->for($tenant)->create();
            $customer = Customer::query()->create(['name' => 'Cliente Confidencial', 'phone' => '11999990000']);
            $professional = Professional::query()->create(['name' => 'Profissional']);
            $category = ServiceCategory::query()->firstOrCreate(['name' => 'Categoria']);
            $service = Service::query()->firstOrCreate(['name' => 'Corte'], [
                'service_category_id' => $category->id,
                'price' => '45.00',
                'duration_minutes' => 30,
            ]);
            $professional->services()->attach($service->id, ['tenant_id' => $tenant->id]);
            $startsAt = CarbonImmutable::parse($start, 'UTC');

            return Appointment::query()->create([
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes(30),
                'price' => $service->price,
                'currency' => $tenant->currency,
            ]);
        });
    }
}
