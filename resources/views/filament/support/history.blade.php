<div class="space-y-4">
    @forelse ($sessions as $session)
        <article class="rounded-lg border border-gray-200 p-3 text-sm dark:border-gray-700">
            <p class="font-semibold">{{ $session->master->name }} · {{ $session->user->name }}</p>
            <p>{{ $session->reason }}</p>
            <p>
                {{ $session->started_at->setTimezone($timezone)->format('d/m/Y H:i') }}
                ·
                @if ($session->ended_at)
                    Encerrada às {{ $session->ended_at->setTimezone($timezone)->format('H:i') }}
                @elseif ($session->expires_at->isPast())
                    Expirada
                @else
                    Ativa até {{ $session->expires_at->setTimezone($timezone)->format('H:i') }}
                @endif
            </p>
        </article>
    @empty
        <p>Nenhum acesso de suporte registrado.</p>
    @endforelse
</div>
