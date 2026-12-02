<?php

namespace App\Filament\Company\Widgets;

use App\Filament\Company\Pages\AppointmentCalendar;
use App\Models\Appointment;
use App\Services\Operations\OperationalOverview;
use App\Support\Tenancy\TenantContext;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

class UpcomingAppointments extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -3;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.company.widgets.upcoming-appointments';

    public static function canView(): bool
    {
        return Gate::allows('viewAny', Appointment::class);
    }

    protected function getViewData(): array
    {
        return [
            'appointments' => app(OperationalOverview::class)->upcomingAppointments(),
            'timezone' => app(TenantContext::class)->get()->timezone,
            'calendarUrl' => AppointmentCalendar::getUrl(),
        ];
    }
}
