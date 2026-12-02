<?php

namespace Tests\Feature\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\TenantStatus;
use App\Jobs\SendAppointmentReminder;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AppointmentReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_queues_only_eligible_bookings_and_worker_sends_once_in_local_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00 UTC'));
        $tenant = Tenant::factory()->create(['timezone' => 'America/Manaus']);
        $other = Tenant::factory()->create();
        $suspended = Tenant::factory()->create(['status' => TenantStatus::Suspended]);
        $record = $this->appointment($tenant, '2026-12-08 12:00 UTC', true, AppointmentStatus::Confirmed);
        $this->appointment($tenant, '2026-12-08 12:01 UTC');
        $this->appointment($tenant, '2026-12-07 12:00 UTC');
        $this->appointment($tenant, '2026-12-07 13:00 UTC', false);
        $this->appointment($tenant, '2026-12-07 13:00 UTC', true, AppointmentStatus::Canceled);
        $this->appointment($suspended, '2026-12-07 13:00 UTC');

        $context = app(TenantContext::class);
        $context->set($other);
        DB::beginTransaction();
        $this->artisan('appointments:queue-reminders')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        DB::rollBack();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertNull($record->refresh()->reminder_request_id);

        $this->artisan('appointments:queue-reminders')->expectsOutput('Lembretes enfileirados: 1')->assertSuccessful();
        $this->artisan('appointments:queue-reminders')->expectsOutput('Lembretes enfileirados: 0')->assertSuccessful();
        $this->assertSame($other, $context->get());
        $requestId = $record->refresh()->reminder_request_id;
        $this->assertDatabaseCount('jobs', 1);

        (new SendAppointmentReminder($other->id, $record->id, $requestId))->handle($context);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertNotNull($record->refresh()->reminder_sent_at);

        (new SendAppointmentReminder($tenant->id, $record->id, $requestId))->handle($context);
        $this->assertSame($other, $context->get());
        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('cliente@example.test', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('08/12/2026 às 08:00', $mail->getTextBody());
        $this->assertStringContainsString('Unidade Centro', $mail->getTextBody());
    }

    public function test_worker_rechecks_cancellation_consent_and_time_before_sending(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00 UTC'));
        $tenant = Tenant::factory()->create();
        $canceled = $this->appointment($tenant, '2026-12-07 14:00 UTC');
        $revoked = $this->appointment($tenant, '2026-12-07 14:00 UTC');
        $expired = $this->appointment($tenant, '2026-12-07 12:05 UTC');
        $this->artisan('appointments:queue-reminders')->expectsOutput('Lembretes enfileirados: 3')->assertSuccessful();

        $context = app(TenantContext::class);
        $context->run($tenant, function () use ($canceled, $revoked): void {
            $canceled->update(['status' => AppointmentStatus::Canceled]);
            $revoked->customer()->firstOrFail()->forceFill(['reminder_email_consented_at' => null])->saveOrFail();
        });
        $this->travel(5)->minutes();

        foreach ([$canceled, $revoked, $expired] as $record) {
            (new SendAppointmentReminder($tenant->id, $record->id, $record->refresh()->reminder_request_id))->handle($context);
            $this->assertNull($record->refresh()->reminder_sent_at);
        }
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    private function appointment(Tenant $tenant, string $time, bool $consented = true, AppointmentStatus $status = AppointmentStatus::Scheduled): Appointment
    {
        return app(TenantContext::class)->run($tenant, function () use ($tenant, $time, $consented, $status): Appointment {
            $customer = Customer::query()->create(['name' => 'Cliente', 'email' => 'cliente@example.test', 'is_active' => true]);
            $customer->forceFill(['reminder_email_consented_at' => $consented ? now() : null])->saveOrFail();
            $professional = Professional::query()->create(['name' => 'Profissional']);
            $category = ServiceCategory::query()->firstOrCreate(['name' => 'Categoria']);
            $service = Service::query()->firstOrCreate(['name' => 'Corte'], [
                'service_category_id' => $category->id,
                'price' => '45.00',
                'duration_minutes' => 30,
            ]);
            $startsAt = CarbonImmutable::parse($time);

            return Appointment::query()->create([
                'branch_id' => Branch::factory()->for($tenant)->create(['name' => 'Unidade Centro '.$professional->id])->id,
                'customer_id' => $customer->id,
                'professional_id' => $professional->id,
                'service_id' => $service->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes(30),
                'status' => $status,
                'price' => $service->price,
                'currency' => $tenant->currency,
            ]);
        });
    }
}
