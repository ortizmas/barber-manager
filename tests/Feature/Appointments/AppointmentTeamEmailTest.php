<?php

namespace Tests\Feature\Appointments;

use App\Enums\Role;
use App\Jobs\SendAppointmentEmail;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AppointmentTeamEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_sends_only_to_a_currently_authorized_subscriber_in_the_job_tenant(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $recipient = User::factory()->forTenant($tenant)->state(['appointment_email_opt_in' => true])->create()
            ->assignRole(Role::Receptionist->value);
        $foreign = User::factory()->forTenant($other)->state(['appointment_email_opt_in' => true])->create()
            ->assignRole(Role::Receptionist->value);
        $context = app(TenantContext::class);
        $context->set($other);

        $job = new SendAppointmentEmail($tenant->id, $recipient->id, 'Novo agendamento pelo portal', '07/12/2026 às 09:00');
        $job->handle($context);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $mail = $messages->sole()->getOriginalMessage();
        $this->assertSame($recipient->email, $mail->getTo()[0]->getAddress());
        $this->assertSame('Novo agendamento pelo portal', $mail->getSubject());
        $this->assertStringContainsString('07/12/2026 às 09:00', $mail->getTextBody());
        $this->assertStringContainsString('/painel/'.$tenant->slug.'/agenda', $mail->getTextBody());

        (new SendAppointmentEmail($tenant->id, $foreign->id, $job->title, $job->time))->handle($context);
        $recipient->forceFill(['appointment_email_opt_in' => false])->saveOrFail();
        $job->handle($context);
        $recipient->forceFill(['appointment_email_opt_in' => true])->saveOrFail();
        $recipient->removeRole(Role::Receptionist->value);
        $job->handle($context);

        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertSame($other, $context->get());
    }
}
