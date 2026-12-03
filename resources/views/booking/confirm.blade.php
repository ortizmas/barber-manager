<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Confirmação de agendamento — {{ $tenant->name }}</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-canvas text-content antialiased">
    <header class="border-b border-brand-800 bg-linear-to-br from-ink to-brand-900 text-white">
        <div class="mx-auto max-w-2xl px-5 py-8 sm:px-8 sm:py-12">
            <p class="text-sm font-semibold text-brand-300">{{ $tenant->name }}</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Confirmação de agendamento</h1>
        </div>
    </header>

    <main class="mx-auto max-w-2xl px-5 py-8 sm:px-8">
        <section class="space-y-5 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/10 sm:p-7" aria-labelledby="booking-summary">
            <h2 id="booking-summary" class="text-xl font-semibold">{{ $appointment->service->name }}</h2>

            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="font-medium">Data e horário</dt>
                    <dd class="text-gray-700">
                        <time datetime="{{ $appointment->starts_at->toIso8601String() }}">
                            {{ $appointment->starts_at->setTimezone($tenant->timezone)->format('d/m/Y H:i') }}
                        </time>
                    </dd>
                </div>
                <div>
                    <dt class="font-medium">Unidade</dt>
                    <dd class="text-gray-700">{{ $appointment->branch->name }}</dd>
                </div>
                <div>
                    <dt class="font-medium">Profissional</dt>
                    <dd class="text-gray-700">{{ $appointment->professional->name }}</dd>
                </div>
            </dl>

            @if ($appointment->status === \App\Enums\AppointmentStatus::Confirmed)
                <p role="status" class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm font-medium text-green-900">
                    Agendamento confirmado.
                </p>
            @else
                <form method="POST" action="{{ $action }}">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-brand-600 px-4 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-700 motion-reduce:transition-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Confirmar agendamento
                    </button>
                </form>
            @endif
        </section>
    </main>
</body>
</html>
