<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Models\Appointment;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AppointmentConfirmationController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, string $appointment, string $token): Response
    {
        $id = filter_var($appointment, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_unless($id !== false && $tenant->isActive(), 404);

        $response = app(TenantContext::class)->run($tenant, function () use ($request, $tenant, $id, $token): Response {
            if ($request->isMethod('POST')) {
                app(ChangeAppointmentStatus::class)->confirmWithToken($id, $token);

                return to_route('appointment-confirmation.show', [
                    'tenant' => $tenant, 'appointment' => $id, 'token' => $token,
                ]);
            }

            $record = Appointment::query()->with(['branch:id,name', 'professional:id,name', 'service:id,name'])->findOrFail($id);
            abort_unless($record->acceptsConfirmationToken($token, CarbonImmutable::now('UTC')), 404);

            return response()->view('booking.confirm', [
                'tenant' => $tenant,
                'appointment' => $record,
                'action' => route('appointment-confirmation.show', [
                    'tenant' => $tenant, 'appointment' => $id, 'token' => $token,
                ]),
            ]);
        });

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
