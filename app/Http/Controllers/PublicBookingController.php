<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\BookPublicAppointment;
use App\Http\Requests\PublicBookingRequest;
use App\Models\Branch;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\Availability\FindAvailableSlots;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PublicBookingController extends Controller
{
    public function show(PublicBookingRequest $request, Tenant $tenant, FindAvailableSlots $availability): View
    {
        $selection = $request->validated();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();
        $professionals = Professional::query()->where('is_active', true)
            ->whereHas('services', fn (Builder $query) => $query->where('services.is_active', true));

        $slots = $selection === [] ? [] : $availability->forPublicBooking(
            $selection['branch_id'],
            $selection['service_id'],
            $selection['date'],
            $selection['professional_id'],
        );
        $repeatedTimes = collect($slots)
            ->countBy(fn (array $slot): string => $slot['starts_at']->setTimezone($tenant->timezone)->format('H:i'))
            ->filter(fn (int $count): bool => $count > 1)
            ->all();

        return view('booking.show', [
            'tenant' => $tenant,
            'today' => $today,
            'selection' => $selection,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'price', 'duration_minutes']),
            'professionals' => $professionals->orderBy('name')->get(['id', 'name']),
            'slots' => $slots,
            'repeatedTimes' => $repeatedTimes,
        ]);
    }

    public function store(PublicBookingRequest $request, Tenant $tenant, BookPublicAppointment $book): RedirectResponse
    {
        $data = $request->validated();

        $startsAt = CarbonImmutable::parse($data['starts_at']);

        try {
            $book->handle(
                $data['branch_id'],
                $data['professional_id'],
                $data['service_id'],
                $startsAt,
                $data['customer_name'],
                (str_starts_with($data['phone'], '+') ? '+' : '').preg_replace('/\D/', '', $data['phone']),
            );
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return to_route('public-booking.show', [
                'tenant' => $tenant,
                'branch_id' => $data['branch_id'],
                'service_id' => $data['service_id'],
                'professional_id' => $data['professional_id'],
                'date' => $startsAt->setTimezone($tenant->timezone)->toDateString(),
            ])->withErrors($exception->errors())->withInput($request->only('customer_name', 'phone'));
        }

        return to_route('public-booking.show', ['tenant' => $tenant])->with('booking-created', true);
    }
}
