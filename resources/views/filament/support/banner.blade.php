@if ($support = request()->attributes->get(\App\Services\Support\CompanySupport::SESSION_KEY))
    <div role="status" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-50">
        <div>
            <strong>Modo suporte</strong>
            <span> · {{ $support->tenant->name }} · {{ $support->user->name }}</span>
            <p>Expira às {{ $support->expires_at->setTimezone($support->tenant->timezone)->format('H:i') }} (horário da empresa).</p>
        </div>
        <form method="POST" action="{{ route('company-support.stop') }}">
            @csrf
            <x-filament::button type="submit" color="warning" size="sm">Encerrar suporte</x-filament::button>
        </form>
    </div>
@endif
