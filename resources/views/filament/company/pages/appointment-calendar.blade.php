<x-filament-panels::page>
    <x-filament::section>
        <form wire:submit="applyFilters" class="space-y-4">
            {{ $this->calendarFilters }}

            <x-filament::button type="submit" color="gray" icon="heroicon-m-funnel">
                Aplicar filtros
            </x-filament::button>
        </form>
    </x-filament::section>

    @php
        $periodStart = $this->periodStart;
        $periodEnd = $this->periodEnd;
        $appointments = $this->appointments;
        $now = \Carbon\CarbonImmutable::now($this->timezone);
        $today = $now->toDateString();
    @endphp

    <section aria-labelledby="calendar-period" class="@container min-w-0 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 id="calendar-period" class="text-lg font-semibold text-gray-950 dark:text-white" aria-live="polite">
                    @if ($mode === 'week')
                        {{ $periodStart->format('d/m/Y') }} a {{ $periodEnd->subDay()->format('d/m/Y') }}
                    @else
                        {{ ucfirst($periodStart->locale('pt_BR')->translatedFormat('l, d/m/Y')) }}
                    @endif
                </h2>
                <p class="text-sm text-gray-600 dark:text-gray-400">Fuso horário: {{ $this->timezone }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <x-filament::icon-button icon="heroicon-m-chevron-left" label="Período anterior" color="gray" class="min-h-11 min-w-11" wire:click="movePeriod(-1)" />
                <x-filament::button color="gray" class="min-h-11" wire:click="goToToday">Hoje</x-filament::button>
                <x-filament::icon-button icon="heroicon-m-chevron-right" label="Próximo período" color="gray" class="min-h-11 min-w-11" wire:click="movePeriod(1)" />

                <div class="flex gap-1" role="group" aria-label="Visualização da agenda">
                    <x-filament::button class="min-h-11" :color="$mode === 'day' ? 'primary' : 'gray'" :aria-pressed="$mode === 'day' ? 'true' : 'false'" wire:click="setMode('day')">
                        Dia
                    </x-filament::button>
                    <x-filament::button class="min-h-11" :color="$mode === 'week' ? 'primary' : 'gray'" :aria-pressed="$mode === 'week' ? 'true' : 'false'" wire:click="setMode('week')">
                        Semana
                    </x-filament::button>
                </div>
            </div>
        </div>

        <div @class([
            'grid gap-3',
            '@min-[38rem]:grid-cols-2 @min-[54rem]:grid-cols-3 @min-[68rem]:grid-cols-4 @min-[86rem]:grid-cols-7' => $mode === 'week',
        ]) wire:loading.class="opacity-60" aria-label="Agendamentos do período">
            @for ($day = $periodStart; $day < $periodEnd; $day = $day->addDay()->startOfDay())
                @php
                    $dayEnd = $day->addDay()->startOfDay();
                    $dayAppointments = $appointments->getCollection()->filter(
                        fn ($appointment) => $appointment->starts_at < $dayEnd && $appointment->ends_at > $day,
                    );
                @endphp

                <section
                    wire:key="calendar-day-{{ $day->toDateString() }}"
                    aria-labelledby="calendar-day-{{ $day->toDateString() }}"
                    class="min-w-0 rounded-xl bg-white p-3 ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10"
                >
                    <h3
                        id="calendar-day-{{ $day->toDateString() }}"
                        @if ($day->toDateString() === $today) aria-current="date" @endif
                        class="mb-3 text-sm font-semibold text-gray-950 dark:text-white"
                    >
                        {{ ucfirst($day->locale('pt_BR')->translatedFormat('D d/m')) }}
                        @if ($day->toDateString() === $today)
                            <span class="sr-only">(hoje)</span>
                        @endif
                    </h3>

                    <ul @class(['grid gap-2', '@min-[38rem]:grid-cols-2 @min-[60rem]:grid-cols-3' => $mode === 'day'])>
                        @forelse ($dayAppointments as $appointment)
                            @php
                                $start = $appointment->starts_at->setTimezone($this->timezone);
                                $end = $appointment->ends_at->setTimezone($this->timezone);
                                $confirmationDueAt = $appointment->status === \App\Enums\AppointmentStatus::Scheduled
                                    ? $appointment->public_booking_confirmation_due_at?->setTimezone($this->timezone)
                                    : null;
                            @endphp
                            <li
                                wire:key="calendar-appointment-{{ $day->toDateString() }}-{{ $appointment->id }}"
                                class="min-w-0 space-y-1 rounded-lg border border-gray-200 p-2 text-sm dark:border-gray-700"
                            >
                                <p class="font-medium tabular-nums text-gray-950 dark:text-white">
                                    <time datetime="{{ $start->toIso8601String() }}">{{ $start->isSameDay($day) ? $start->format('H:i') : $start->format('d/m H:i') }}</time>
                                    <span aria-hidden="true">–</span>
                                    <span class="sr-only">até</span>
                                    <time datetime="{{ $end->toIso8601String() }}">{{ $end->isSameDay($day) ? $end->format('H:i') : $end->format('d/m H:i') }}</time>
                                </p>
                                <p class="wrap-break-word font-semibold text-gray-950 dark:text-white">{{ $appointment->service->name }}</p>
                                <p class="wrap-break-word text-gray-700 dark:text-gray-300">{{ $appointment->customer->name }}</p>
                                <p class="wrap-break-word text-xs text-gray-600 dark:text-gray-400">{{ $appointment->professional->name }} · {{ $appointment->branch->name }}</p>
                                @if ($confirmationDueAt)
                                    <x-filament::badge :color="$now < $confirmationDueAt ? 'warning' : 'gray'" size="sm">
                                        {{ $now < $confirmationDueAt ? 'Aguardando confirmação' : 'Prazo de confirmação vencido' }}
                                    </x-filament::badge>
                                    <p class="text-xs text-gray-600 dark:text-gray-400">
                                        Prazo <time datetime="{{ $confirmationDueAt->toIso8601String() }}">{{ $confirmationDueAt->format('d/m/Y H:i:s') }}</time>
                                    </p>
                                @else
                                    <x-filament::badge :color="$appointment->status->color()" size="sm">
                                        {{ $appointment->status->getLabel() }}
                                    </x-filament::badge>
                                @endif

                                @if ($appointment->payment_exists)
                                    <x-filament::badge color="success" size="sm">Pago</x-filament::badge>
                                @elseif ($appointment->club_visit_exists)
                                    <x-filament::badge color="success" size="sm">Coberto pelo clube</x-filament::badge>
                                @elseif ($appointment->status === \App\Enums\AppointmentStatus::Completed && $appointment->price === '0.00')
                                    <x-filament::badge color="gray" size="sm">Sem cobrança</x-filament::badge>
                                @elseif ($appointment->canReceivePayment())
                                    @can('pay', $appointment)
                                        <x-filament::button
                                            size="xs"
                                            class="mt-1 w-full whitespace-normal"
                                            wire:click="mountAction('recordPayment', { appointment: {{ $appointment->id }} })"
                                        >
                                            Registrar pagamento
                                        </x-filament::button>
                                    @endcan
                                @endif

                                @if ($appointment->status === \App\Enums\AppointmentStatus::Completed && !$appointment->payment_exists && !$appointment->club_visit_exists && app(\App\Services\Subscriptions\PlanAccess::class)->allows(\App\Enums\PlanFeature::Loyalty))
                                    @can('pay', $appointment)
                                        <x-filament::button
                                            size="xs"
                                            color="gray"
                                            class="mt-1 w-full whitespace-normal"
                                            wire:click="mountAction('useClubVisit', { appointment: {{ $appointment->id }} })"
                                        >
                                            Usar clube
                                        </x-filament::button>
                                    @endcan
                                @endif

                                @can('update', $appointment)
                                    @if ($appointment->canConfirm($now))
                                        <x-filament::button
                                            size="xs"
                                            color="gray"
                                            class="mt-1 w-full"
                                            wire:click="mountAction('transitionAppointment', { appointment: {{ $appointment->id }}, status: 'confirmed' })"
                                        >
                                            Confirmar
                                        </x-filament::button>
                                        <x-filament::button
                                            size="xs"
                                            color="gray"
                                            class="mt-1 w-full"
                                            wire:click="mountAction('confirmationLink', { appointment: {{ $appointment->id }} })"
                                        >
                                            Gerar link
                                        </x-filament::button>
                                    @endif
                                    @foreach ($appointment->status->attendanceTransitions() as $target)
                                        @if ($appointment->canChangeAttendanceStatus($target, $now))
                                            <x-filament::button
                                                size="xs"
                                                :color="$target === \App\Enums\AppointmentStatus::NoShow ? 'gray' : 'primary'"
                                                class="mt-1 w-full whitespace-normal"
                                                wire:click="mountAction('transitionAppointment', { appointment: {{ $appointment->id }}, status: '{{ $target->value }}' })"
                                            >
                                                {{ $target->calendarActionLabel() }}
                                            </x-filament::button>
                                        @endif
                                    @endforeach
                                    @if ($appointment->canChangeReservation())
                                        @can('viewAny', \App\Models\WorkSchedule::class)
                                            <x-filament::button
                                                size="xs"
                                                color="gray"
                                                class="mt-1 w-full"
                                                wire:click="mountAction('rescheduleAppointment', { appointment: {{ $appointment->id }} })"
                                            >
                                                Reagendar
                                            </x-filament::button>
                                        @endcan
                                        <x-filament::button
                                            size="xs"
                                            color="danger"
                                            outlined
                                            class="mt-1 w-full whitespace-normal"
                                            wire:click="mountAction('cancelAppointment', { appointment: {{ $appointment->id }} })"
                                        >
                                            Cancelar agendamento
                                        </x-filament::button>
                                    @endif
                                @endcan
                            </li>
                        @empty
                            <li class="text-sm text-gray-600 dark:text-gray-400">Sem agendamentos</li>
                        @endforelse
                    </ul>
                </section>
            @endfor
        </div>

        @if ($appointments->hasPages())
            <x-filament::pagination :paginator="$appointments" />
        @endif
    </section>
</x-filament-panels::page>
