<?php

namespace Tests\Feature\Booking;

use App\Actions\Appointments\BookPublicAppointment;
use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Filament\Company\Livewire\AppointmentNotifications;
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
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Filament\UpdatesLivewirePage;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    use RefreshDatabase, UpdatesLivewirePage;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'name' => 'Barbearia Aurora',
            'public_booking_enabled' => true,
            'timezone' => 'America/Manaus',
            'currency' => 'BRL',
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00 UTC'));
    }

    public function test_guest_sees_only_public_active_catalogue_and_local_slots(): void
    {
        $selection = $this->catalogue($this->tenant, 'Local');
        $this->catalogue(Tenant::factory()->create(['public_booking_enabled' => true]), 'Externo');

        app(TenantContext::class)->run($this->tenant, function (): void {
            Branch::factory()->for($this->tenant)->create(['name' => 'Unidade Inativa', 'is_active' => false]);
            Professional::query()->create(['name' => 'Profissional Inativo', 'is_active' => false]);
            $category = ServiceCategory::query()->sole();
            Service::query()->create([
                'name' => 'Serviço Inativo',
                'service_category_id' => $category->id,
                'price' => '10.00',
                'duration_minutes' => 15,
                'is_active' => false,
            ]);
            Customer::query()->create(['name' => 'Cliente Privado', 'phone' => '11988887777']);
        });

        $context = app(TenantContext::class);
        $this->get($this->url($selection))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Barbearia Aurora')
            ->assertSee('Profissional Local')
            ->assertSee('09:00')
            ->assertSee('2026-12-07T13:00:00+00:00')
            ->assertSee('name="_token"', false)
            ->assertDontSee('Externo')
            ->assertDontSee('Inativo')
            ->assertDontSee('Inativa')
            ->assertDontSee('Cliente Privado')
            ->assertDontSee('11988887777');
        $this->assertFalse($context->has());
        $this->assertFalse(Gate::allows('create', Appointment::class));
    }

    public function test_privacy_notice_uses_only_the_company_public_contact_and_invalid_booking_keeps_no_old_contact_data(): void
    {
        $this->tenant->update(['email' => 'administracao@example.test', 'privacy_contact_email' => 'privacidade@example.test']);
        Tenant::factory()->create(['privacy_contact_email' => 'externo@example.test']);
        $selection = $this->catalogue($this->tenant, 'Local');
        $url = $this->url($selection);

        $this->get($url)->assertOk()
            ->assertSee('Privacidade do agendamento')->assertSee('privacidade@example.test')
            ->assertDontSee('administracao@example.test')->assertDontSee('externo@example.test');

        $this->from($url)->post($this->url(), ['phone' => 'invalido'] + $this->bookingData($selection))
            ->assertRedirect($url)->assertSessionHasErrors('phone')
            ->assertSessionMissing('_old_input.phone')->assertSessionMissing('_old_input.customer_name');

        $this->assertDatabaseEmpty('customers');
        $this->get($url)->assertOk()->assertDontSee('Cliente Visitante');
    }

    public function test_guest_can_book_and_the_confirmation_exposes_no_customer_details(): void
    {
        $selection = $this->catalogue($this->tenant, 'Local');

        $response = $this->from($this->url($selection))->post($this->url(), $this->bookingData($selection) + [
            'tenant_id' => Tenant::factory()->create()->id,
            'price' => '0',
            'status' => AppointmentStatus::Confirmed->value,
        ]);

        $response->assertRedirect($this->url())->assertSessionHas('booking-created', true);
        $this->get($this->url())->assertOk()->assertSee('Aguardando confirmação')
            ->assertDontSee('Cliente Visitante')->assertDontSee('11987654321');

        $context = app(TenantContext::class);
        $context->run($this->tenant, function () use ($selection): void {
            $appointment = Appointment::query()->with('customer')->sole();
            $this->assertSame($this->tenant->id, $appointment->tenant_id);
            $this->assertSame($selection['professional_id'], $appointment->professional_id);
            $this->assertSame(AppointmentStatus::Scheduled, $appointment->status);
            $this->assertSame('2026-12-07 12:59:00', $appointment->public_booking_confirmation_due_at->toDateTimeString());
            $this->assertSame('45.50', $appointment->price);
            $this->assertSame('2026-12-07 13:30:00', $appointment->ends_at->toDateTimeString());
            $this->assertSame('Cliente Visitante', $appointment->customer->name);
            $this->assertSame('11987654321', $appointment->customer->phone);
        });
        $this->assertFalse($context->has());
    }

    public function test_configured_public_bookings_hold_the_slot_and_show_the_utc_deadline_in_local_time(): void
    {
        $this->tenant->update(['public_booking_confirmation_minutes' => 30]);
        $selection = $this->catalogue($this->tenant, 'Local');

        $this->get($this->url($selection))->assertOk()->assertSee('Autorizo a barbearia');
        $this->post($this->url(), $this->bookingData($selection) + [
            'public_booking_confirmation_due_at' => '2026-12-09T00:00:00Z',
            'whatsapp_consent' => '1',
        ])->assertRedirect($this->url());

        $this->get($this->url())->assertOk()
            ->assertSee('Aguardando confirmação')
            ->assertSee('07/12/2026 08:30:00');

        app(TenantContext::class)->run($this->tenant, function (): void {
            $appointment = Appointment::query()->occupying()->with('customer')->sole();
            $this->assertSame('2026-12-07 12:00:00', $appointment->customer->whatsapp_consented_at->toDateTimeString());
            $this->assertSame('2026-12-07 12:30:00', $appointment->public_booking_confirmation_due_at->toDateTimeString());
            $this->assertTrue($appointment->canConfirm(CarbonImmutable::parse('2026-12-07 12:29:59 UTC')));
            $this->assertFalse($appointment->canConfirm(CarbonImmutable::parse('2026-12-07 12:30:00 UTC')));
        });

        $this->postJson($this->url(), $this->bookingData($selection))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_at');
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_the_portal_reopens_the_slot_at_the_deadline_without_waiting_for_cron(): void
    {
        $this->tenant->update(['public_booking_confirmation_minutes' => 30]);
        $selection = $this->catalogue($this->tenant, 'Local');
        $payload = $this->bookingData($selection);
        $slot = 'name="starts_at" value="2026-12-07T13:00:00+00:00"';
        $this->post($this->url(), $payload)->assertRedirect($this->url());
        $this->get($this->url($selection))->assertOk()->assertDontSee($slot, false);

        $this->travel(30)->minutes();
        $this->get($this->url($selection))->assertOk()->assertSee($slot, false);
        $this->assertDatabaseEmpty('appointment_status_changes');
        $this->post($this->url(), $payload)->assertRedirect($this->url());

        $this->assertDatabaseCount('appointments', 2);
        $this->assertDatabaseHas('appointment_status_changes', [
            'tenant_id' => $this->tenant->id, 'previous_status' => 'scheduled', 'new_status' => 'expired', 'actor_id' => null,
        ]);
        $this->get($this->url($selection))->assertOk()->assertDontSee($slot, false);
    }

    public function test_pending_reservations_are_limited_for_equivalent_phone_formats(): void
    {
        config(['security.max_pending_bookings_per_contact' => 1]);
        $first = $this->catalogue($this->tenant, 'Local');
        $second = $this->catalogue($this->tenant, 'Segundo');
        $this->post($this->url(), $this->bookingData($first))->assertRedirect();

        $secondBooking = array_replace($this->bookingData($second), ['phone' => '+55 11 98765-4321']);
        $this->postJson($this->url(), $secondBooking)->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertDatabaseCount('appointments', 1);

        $this->travel(59)->minutes();
        $secondBooking['starts_at'] = '2026-12-07T13:15:00+00:00';
        $this->post($this->url(), $secondBooking)->assertRedirect();
        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_whatsapp_opt_in_requires_a_number_that_can_be_used_for_the_message(): void
    {
        $this->tenant->update(['public_booking_confirmation_minutes' => 30]);
        $selection = $this->catalogue($this->tenant, 'Local');

        $this->postJson($this->url(), array_replace($this->bookingData($selection), [
            'phone' => '00123456789',
            'whatsapp_consent' => '1',
        ]))->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->assertDatabaseEmpty('customers');
        $this->assertDatabaseEmpty('appointments');
    }

    public function test_long_deadline_is_capped_before_the_service(): void
    {
        $this->tenant->update(['public_booking_confirmation_minutes' => 1440]);
        $selection = $this->catalogue($this->tenant, 'Local');

        $this->post($this->url(), $this->bookingData($selection))->assertRedirect($this->url());

        app(TenantContext::class)->run($this->tenant, function (): void {
            $appointment = Appointment::query()->sole();
            $this->assertSame('2026-12-07 12:59:00', $appointment->public_booking_confirmation_due_at->toDateTimeString());
            $this->assertNull($appointment->customer->whatsapp_consented_at);
        });
    }

    public function test_public_booking_notifies_only_authorized_local_users_and_inbox_scopes_updates(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Queue::fake([SendAppointmentEmail::class]);
        $foreign = Tenant::factory()->create();
        $recipient = User::factory()->forTenant($this->tenant)->state(['appointment_email_opt_in' => true])->create()->assignRole(Role::Receptionist->value);
        $colleague = User::factory()->forTenant($this->tenant)->create()->assignRole(Role::Manager->value);
        User::factory()->forTenant($this->tenant)->create();
        User::factory()->forTenant($this->tenant)->create(['is_active' => false])->assignRole(Role::Receptionist->value);
        User::factory()->forTenant($foreign)->state(['appointment_email_opt_in' => true])->create()->assignRole(Role::Receptionist->value);
        User::factory()->create()->assignRole(Role::Master->value);
        $selection = $this->catalogue($this->tenant, 'Local');

        $this->post($this->url(), $this->bookingData($selection))->assertRedirect($this->url());
        $this->post($this->url(), $this->bookingData($selection))->assertSessionHasErrors('starts_at');
        $this->assertDatabaseCount('notifications', 2);
        Queue::assertPushed(SendAppointmentEmail::class, fn (SendAppointmentEmail $job): bool => $job->tenantId === $this->tenant->id
            && $job->userId === $recipient->id && $job->afterCommit && $job->title === 'Novo agendamento pelo portal');
        Queue::assertPushed(SendAppointmentEmail::class, 1);
        $notice = $recipient->notifications()->sole();
        $otherNotice = $colleague->notifications()->sole();
        $this->assertSame((string) $this->tenant->id, $notice->data['tenant_id']);
        $this->assertSame('07/12/2026 às 09:00', $notice->data['body']);
        $this->assertStringNotContainsString('11987654321', json_encode($notice->data));

        // A historical notification remains inaccessible even if the recipient ID matches.
        $oldNotice = $recipient->notifications()->create([
            'id' => Str::uuid()->toString(),
            'type' => $notice->type,
            'data' => Notification::make()->title('Aviso de outra empresa')->getDatabaseMessage()
                + ['tenant_id' => (string) $foreign->id],
        ]);
        $url = '/painel/'.$this->tenant->slug.'/agenda';
        $this->actingAs($recipient);
        $page = $this->get($url)->assertOk();
        $opened = $this->updatePage($page, AppointmentNotifications::class, ['isOpen' => true])
            ->assertOk()->assertSee('Novo agendamento pelo portal')->assertSee('Abrir agenda')
            ->assertDontSee('Aviso de outra empresa');
        $snapshot = $opened->json('components.0.snapshot');
        foreach ([$otherNotice, $oldNotice, $notice] as $record) {
            $this->updateSnapshot($snapshot, [], 'markNotificationAsRead', [$record->id])->assertOk();
        }
        $this->assertNotNull($notice->refresh()->read_at);
        $this->assertNull($otherNotice->refresh()->read_at);
        $this->assertNull($oldNotice->refresh()->read_at);

        $recipient->removeRole(Role::Receptionist->value);
        $this->updateSnapshot($snapshot, [], 'markNotificationAsUnread', [$notice->id])
            ->assertOk()->assertDontSee('Novo agendamento pelo portal');
        $this->assertNotNull($notice->refresh()->read_at);
    }

    public function test_foreign_and_stale_choices_are_rejected_without_orphan_customers(): void
    {
        $local = $this->catalogue($this->tenant, 'Local');
        $foreign = $this->catalogue(Tenant::factory()->create(['public_booking_enabled' => true]), 'Externo');

        $this->get($this->url($foreign))->assertOk()->assertSee('Nenhum horário disponível')
            ->assertDontSee('Profissional Externo');
        $this->postJson($this->url(), $this->bookingData($foreign))
            ->assertUnprocessable()->assertJsonValidationErrors('service_id');

        foreach (['branch_id', 'professional_id'] as $key) {
            $this->postJson($this->url(), array_replace($this->bookingData($local), [$key => $foreign[$key]]))
                ->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        }

        $this->post($this->url(), $this->bookingData($local))->assertRedirect($this->url());
        $this->post($this->url(), $this->bookingData($local))
            ->assertRedirect($this->url($local))->assertSessionHasErrors('starts_at')
            ->assertSessionMissing('_old_input.phone')->assertSessionMissing('_old_input.customer_name');
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_reusing_someone_elses_phone_does_not_modify_or_reuse_their_customer_record(): void
    {
        $selection = $this->catalogue($this->tenant, 'Local');
        $existing = app(TenantContext::class)->run($this->tenant, fn () => Customer::query()->create([
            'name' => 'Cadastro anterior',
            'phone' => '11987654321',
        ]));

        $this->post($this->url(), $this->bookingData($selection))->assertRedirect($this->url());

        $this->assertDatabaseHas('customers', ['id' => $existing->id, 'name' => 'Cadastro anterior']);
        $this->assertDatabaseMissing('appointments', ['customer_id' => $existing->id]);
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_disabled_suspended_and_missing_portals_are_unavailable(): void
    {
        $selection = $this->catalogue($this->tenant, 'Local');
        $this->tenant->update(['public_booking_enabled' => false]);
        $this->get($this->url())->assertNotFound();
        $this->post($this->url(), $this->bookingData($selection))->assertNotFound();

        $this->tenant->update(['public_booking_enabled' => true, 'status' => TenantStatus::Suspended]);
        $this->get($this->url())->assertNotFound();
        $this->post($this->url(), $this->bookingData($selection))->assertNotFound();

        $this->get('/agendar/barbearia-que-nao-existe')->assertNotFound();
        $this->assertDatabaseEmpty('appointments');
    }

    public function test_rejects_invalid_contact_and_time_and_limits_write_requests_separately(): void
    {
        $selection = $this->catalogue($this->tenant, 'Local');
        $payload = array_replace($this->bookingData($selection), [
            'starts_at' => 'amanhã',
            'phone' => '123',
            'customer_name' => '',
        ]);

        for ($i = 0; $i < 8; $i++) {
            $this->postJson($this->url(), $payload)->assertUnprocessable()
                ->assertJsonValidationErrors(['starts_at', 'phone', 'customer_name']);
        }

        $this->postJson($this->url(), $this->bookingData($selection))->assertTooManyRequests();
        $this->get($this->url($selection))->assertOk();
        $this->assertDatabaseEmpty('appointments');
        $this->assertDatabaseEmpty('customers');
    }

    public function test_public_post_rejects_a_missing_csrf_token(): void
    {
        $selection = $this->catalogue($this->tenant, 'Local');
        $this->app->instance('env', 'local');

        try {
            $this->post($this->url(), $this->bookingData($selection))->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertDatabaseEmpty('appointments');
        $this->assertDatabaseEmpty('customers');
    }

    public function test_public_action_requires_a_tenant_context(): void
    {
        $this->expectException(AuthorizationException::class);

        app(BookPublicAppointment::class)->handle(1, 1, 1, CarbonImmutable::now(), 'Visitante', '11987654321');
    }

    private function catalogue(Tenant $tenant, string $suffix): array
    {
        return app(TenantContext::class)->run($tenant, function () use ($tenant, $suffix): array {
            $branch = Branch::factory()->for($tenant)->create(['name' => 'Unidade '.$suffix, 'is_active' => true]);
            $professional = Professional::query()->create(['name' => 'Profissional '.$suffix]);
            $category = ServiceCategory::query()->create(['name' => 'Categoria '.$suffix]);
            $service = Service::query()->create([
                'service_category_id' => $category->id,
                'name' => 'Corte '.$suffix,
                'price' => '45.50',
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

            return ['branch_id' => $branch->id, 'service_id' => $service->id, 'professional_id' => $professional->id];
        });
    }

    private function bookingData(array $selection): array
    {
        return $selection + [
            'starts_at' => '2026-12-07T13:00:00+00:00',
            'customer_name' => 'Cliente Visitante',
            'phone' => '(11) 98765-4321',
        ];
    }

    private function url(array $selection = []): string
    {
        return route('public-booking.show', ['tenant' => $this->tenant] + ($selection === [] ? [] : $selection + ['date' => '2026-12-07']));
    }
}
