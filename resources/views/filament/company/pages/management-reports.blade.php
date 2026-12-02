<x-filament-panels::page>
    <x-filament::section>
        <form wire:submit="applyFilters" class="space-y-4">
            {{ $this->reportFilters }}

            <x-filament::button type="submit" color="gray" icon="heroicon-m-funnel">
                Aplicar filtros
            </x-filament::button>
        </form>
        @include('filament.company.components.report-export-button', ['type' => \App\Enums\ReportExportType::Appointments, 'filters' => $appliedFilters])
    </x-filament::section>

    @php
        $report = $this->report;
        $format = static fn (int $value): string => \Illuminate\Support\Number::format($value, locale: 'pt_BR');
        $columns = ['total' => 'Agendamentos', 'completed' => 'Concluídos', 'canceled' => 'Cancelados', 'no_show' => 'Ausências'];
    @endphp

    <div class="grid min-w-0 gap-6" wire:loading.class="opacity-60" aria-live="polite">
        <x-filament::section class="min-w-0" heading="Atendimentos no período"
            :description="\Carbon\CarbonImmutable::parse($appliedFilters['from'])->format('d/m/Y').' a '.\Carbon\CarbonImmutable::parse($appliedFilters['until'])->format('d/m/Y')">
            <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ($columns as $key => $label)
                    <div>
                        <dt class="text-sm text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ $format($report['summary']->$key) }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

        <x-filament::section class="min-w-0" heading="Detalhamento dos atendimentos">
            @if ($report['breakdown']->isEmpty())
                <p class="text-sm text-gray-600 dark:text-gray-400">Nenhum agendamento para o período e a unidade.</p>
            @else
                <div class="min-w-0 overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-primary-500"
                    role="region" aria-label="Detalhamento dos atendimentos" tabindex="0">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th scope="col" class="py-2 pe-4 text-start">{{ $report['grouping']->getLabel() }}</th>
                                @foreach ($columns as $label)
                                    <th scope="col" class="py-2 ps-4 text-end whitespace-nowrap">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['breakdown'] as $row)
                                <tr class="border-b border-gray-200 last:border-b-0 dark:border-gray-700">
                                    <th scope="row" class="py-2 pe-4 text-start font-medium wrap-anywhere">{{ $row->name }}</th>
                                    @foreach ($columns as $key => $label)
                                        <td class="py-2 ps-4 text-end tabular-nums">{{ $format($row->$key) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($report['breakdown']->hasPages())
                <x-filament::pagination :paginator="$report['breakdown']" class="mt-4" />
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
