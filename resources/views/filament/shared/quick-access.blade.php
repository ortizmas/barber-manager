<x-filament-widgets::widget @class(['fi-wi-quick-access', 'hidden' => $links === []])>
    @if ($links !== [])
        <x-filament::section heading="Acesso rápido">
            <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
                @foreach ($links as $link)
                    <li class="min-w-0">
                        <a href="{{ $link['url'] }}" class="group flex min-h-12 items-center gap-3 rounded-xl border border-gray-200 px-3 py-2.5 text-sm font-medium text-gray-900 transition-colors hover:border-primary-400 hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:border-white/10 dark:text-gray-100 dark:hover:border-primary-400 dark:hover:bg-primary-400/10">
                            <x-filament::icon :icon="$link['icon']" class="size-5 shrink-0 text-primary-700 dark:text-primary-400" />
                            <span class="min-w-0 flex-1 wrap-anywhere">{{ $link['label'] }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-right" class="size-4 shrink-0 text-gray-500" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
