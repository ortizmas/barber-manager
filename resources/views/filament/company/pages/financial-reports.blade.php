<x-filament-panels::page>
    <x-filament::section>
        <form wire:submit="applyFilters" class="space-y-4">
            {{ $this->reportFilters }}

            <x-filament::button type="submit" color="gray" icon="heroicon-m-funnel">
                Aplicar filtros
            </x-filament::button>
        </form>
        @include('filament.company.components.report-export-button', ['type' => \App\Enums\ReportExportType::Financial, 'filters' => $appliedFilters])
    </x-filament::section>

    @php
        $report = $this->report;
        $format = static function (string $amount): string {
            [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
            return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).','.str_pad($fraction, 2, '0');
        };
    @endphp

    <div class="grid min-w-0 gap-6 xl:grid-cols-2" wire:loading.class="opacity-60">
        <x-filament::section class="min-w-0" heading="Realizado no período">
            @forelse ($report['realized'] as $row)
                <div class="border-b border-gray-200 py-3 last:border-b-0 dark:border-gray-700">
                    <h3 class="mb-2 text-sm font-semibold">{{ $row->currency }}</h3>
                    <dl class="grid gap-2 sm:grid-cols-3">
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">Receitas</dt><dd class="font-semibold tabular-nums">{{ $format($row->income) }}</dd></div>
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">Despesas</dt><dd class="font-semibold tabular-nums">{{ $format($row->expenses) }}</dd></div>
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">Saldo realizado</dt><dd class="font-semibold tabular-nums">{{ $format($row->balance) }}</dd></div>
                    </dl>
                </div>
            @empty
                <p class="text-sm text-gray-600 dark:text-gray-400">Sem movimentações para o período e a unidade.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section class="min-w-0" heading="Contas em aberto" description="Vencimentos no período selecionado">
            @forelse ($report['pending'] as $row)
                <div class="border-b border-gray-200 py-3 last:border-b-0 dark:border-gray-700">
                    <h3 class="mb-2 text-sm font-semibold">{{ $row->currency }}</h3>
                    <dl class="grid gap-2 sm:grid-cols-2">
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">A receber</dt><dd class="font-semibold tabular-nums">{{ $format($row->receivable) }}</dd></div>
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">A pagar</dt><dd class="font-semibold tabular-nums">{{ $format($row->payable) }}</dd></div>
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">A receber vencido</dt><dd class="font-semibold tabular-nums">{{ $format($row->overdue_receivable) }}</dd></div>
                        <div><dt class="text-sm text-gray-600 dark:text-gray-400">A pagar vencido</dt><dd class="font-semibold tabular-nums">{{ $format($row->overdue_payable) }}</dd></div>
                    </dl>
                </div>
            @empty
                <p class="text-sm text-gray-600 dark:text-gray-400">Sem contas em aberto para o período e a unidade.</p>
            @endforelse
        </x-filament::section>
    </div>

    <x-filament::section class="min-w-0" heading="Movimentações por categoria">
        @if ($report['categories']->isEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-400">Sem categorias com movimentações nesta página.</p>
        @else
            <div class="min-w-0 overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-primary-500"
                    role="region" aria-label="Movimentações por categoria" tabindex="0">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th scope="col" class="py-2 pe-3 text-start">Categoria</th>
                            <th scope="col" class="py-2 pe-3 text-start">Tipo</th>
                            <th scope="col" class="py-2 pe-3 text-start">Moeda</th>
                            <th scope="col" class="py-2 text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['categories'] as $row)
                            <tr class="border-b border-gray-200 last:border-b-0 dark:border-gray-700">
                                <th scope="row" class="py-2 pe-3 text-start font-medium wrap-anywhere">{{ $row->name }}</th>
                                <td class="py-2 pe-3">{{ \App\Enums\FinancialCategoryType::from($row->type)->getLabel() }}</td>
                                <td class="py-2 pe-3">{{ $row->currency }}</td>
                                <td class="py-2 text-end tabular-nums">{{ $format($row->total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($report['categories']->hasPages())
            <x-filament::pagination :paginator="$report['categories']" class="mt-4" />
        @endif
    </x-filament::section>
</x-filament-panels::page>
