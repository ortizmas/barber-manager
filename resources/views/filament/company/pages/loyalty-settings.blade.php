<x-filament-panels::page>
    <x-filament::section heading="Regra de pontos">
        <form wire:submit="save" class="space-y-4">
            {{ $this->programForm }}

            <x-filament::button type="submit">
                Salvar programa
            </x-filament::button>
        </form>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
