<x-filament-widgets::widget>
    <x-filament::section heading="Próximos atendimentos de hoje" icon="heroicon-o-clock">
        <x-slot name="afterHeader">
            <x-filament::button :href="$calendarUrl" tag="a" color="gray" size="sm">
                Abrir agenda
            </x-filament::button>
        </x-slot>
        @if ($appointments->isEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-400">Nenhum atendimento previsto para o restante do dia.</p>
        @else
            <ol class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($appointments as $appointment)
                    <li class="grid gap-x-5 gap-y-2 py-3 first:pt-0 last:pb-0 sm:grid-cols-[auto_1fr_auto] sm:items-center">
                        <time datetime="{{ $appointment->starts_at->toIso8601String() }}"
                              class="text-sm font-semibold tabular-nums text-gray-950 dark:text-white">
                            {{ $appointment->starts_at->setTimezone($timezone)->format('H:i') }}
                        </time>
                        <div>
                            <p class="break-words text-sm font-medium text-gray-950 dark:text-white">{{ $appointment->customer?->name }}</p>
                            <p class="break-words text-sm text-gray-600 dark:text-gray-400">
                                {{ collect([$appointment->service?->name, $appointment->professional?->name, $appointment->branch?->name])->filter()->implode(' · ') }}
                            </p>
                        </div>
                        <x-filament::badge :color="$appointment->status->color()" class="justify-self-start">
                            {{ $appointment->status->getLabel() }}
                        </x-filament::badge>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
