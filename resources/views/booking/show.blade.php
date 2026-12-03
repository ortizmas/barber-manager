<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agendar horário — {{ $tenant->name }}</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-canvas text-content antialiased">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:z-30 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-3 focus:text-brand-800">
        Ir para o conteúdo
    </a>
    <header class="sticky top-0 z-20 border-b border-white/10 bg-linear-to-br from-ink to-brand-900 text-white">
        <div class="mx-auto flex max-w-5xl flex-col gap-2 px-5 py-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-6 sm:px-8">
            <a href="{{ route('public-booking.show', ['tenant' => $tenant]) }}"
               class="flex min-w-0 items-center gap-3 rounded-lg py-1 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300">
                <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand-400/15 text-sm font-semibold text-brand-300 ring-1 ring-inset ring-brand-300/25">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($tenant->name, 0, 1)) }}</span>
                <span class="truncate text-sm font-semibold sm:text-base">{{ $tenant->name }}</span>
            </a>

            <nav aria-label="Portal de agendamento" class="flex shrink-0 items-center gap-2 text-sm">
                <a href="#agendamento" class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-3 font-semibold text-white transition-colors hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-300 motion-reduce:transition-none">Agendar</a>
                <a href="#privacidade" class="inline-flex min-h-11 items-center rounded-lg px-3 font-medium text-brand-100 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-300 motion-reduce:transition-none">Privacidade</a>
            </nav>
        </div>
    </header>

    <main id="conteudo" tabindex="-1" class="mx-auto grid max-w-5xl scroll-mt-32 gap-6 px-5 py-7 sm:px-8 sm:py-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl lg:col-span-2">Agendar horário</h1>

        @if (session('booking-created'))
            <p role="status" class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm font-medium text-green-900 lg:col-span-2">
                Agendamento registrado. Você já pode fechar esta página.
            </p>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900 lg:col-span-2">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section id="agendamento" class="scroll-mt-32 self-start rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/10 sm:p-7" aria-labelledby="selection-title">
            <h2 id="selection-title" class="text-xl font-semibold">Escolha o atendimento</h2>

            @if ($branches->isEmpty() || $services->isEmpty() || $professionals->isEmpty())
                <p class="mt-3 text-sm text-gray-600">Ainda não há atendimentos disponíveis para reserva online.</p>
            @else
                <form method="GET" action="{{ route('public-booking.show', ['tenant' => $tenant]) }}" class="mt-5 space-y-4">
                    <div>
                        <label for="branch_id" class="mb-1 block text-sm font-medium">Unidade</label>
                        <select id="branch_id" name="branch_id" required class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                            <option value="">Selecione a unidade</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected(($selection['branch_id'] ?? null) == $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="service_id" class="mb-1 block text-sm font-medium">Serviço</label>
                        <select id="service_id" name="service_id" required class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                            <option value="">Selecione o serviço</option>
                            @foreach ($services as $service)
                                <option value="{{ $service->id }}" @selected(($selection['service_id'] ?? null) == $service->id)>
                                    {{ $service->name }} · {{ Illuminate\Support\Number::currency($service->price, in: $tenant->currency, locale: 'pt_BR') }} · {{ $service->duration_minutes }} min
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="professional_id" class="mb-1 block text-sm font-medium">Profissional</label>
                            <select id="professional_id" name="professional_id" required class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                                <option value="">Selecione</option>
                                @foreach ($professionals as $professional)
                                    <option value="{{ $professional->id }}" @selected(($selection['professional_id'] ?? null) == $professional->id)>{{ $professional->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="date" class="mb-1 block text-sm font-medium">Data</label>
                            <input id="date" name="date" type="date" value="{{ $selection['date'] ?? $today }}" min="{{ $today }}" required class="min-w-0 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        </div>
                    </div>

                    <button type="submit" class="w-full rounded-lg bg-brand-600 px-4 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-700 motion-reduce:transition-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Buscar horários
                    </button>
                </form>
            @endif
        </section>

        @if ($selection !== [])
            <section class="self-start rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/10 sm:p-7" aria-labelledby="slots-title">
                <h2 id="slots-title" class="text-xl font-semibold">Horários disponíveis</h2>
                <p class="mt-1 text-sm text-gray-600">Fuso horário da barbearia ({{ $tenant->timezone }})</p>

                @if ($slots === [])
                    <p class="mt-4 text-sm text-gray-700">Nenhum horário disponível. Escolha outra data, serviço ou profissional.</p>
                @else
                    <form method="POST" action="{{ route('public-booking.store', ['tenant' => $tenant]) }}" class="mt-5 space-y-5">
                        @csrf
                        @foreach (['branch_id', 'service_id', 'professional_id'] as $key)
                            <input type="hidden" name="{{ $key }}" value="{{ $selection[$key] }}">
                        @endforeach

                        <fieldset>
                            <legend class="sr-only">Escolha um horário</legend>
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-3">
                                @foreach ($slots as $slot)
                                    @php($local = $slot['starts_at']->setTimezone($tenant->timezone))
                                    <label class="block">
                                        <input type="radio" class="peer sr-only" name="starts_at" value="{{ $slot['starts_at']->toIso8601String() }}" required @checked(old('starts_at') === $slot['starts_at']->toIso8601String())>
                                        <span class="block cursor-pointer rounded-lg border border-gray-300 px-2 py-2.5 text-center text-sm font-semibold hover:bg-brand-50 peer-checked:border-brand-600 peer-checked:bg-brand-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-600 peer-focus-visible:ring-offset-2">
                                            {{ $local->format('H:i') }}
                                            @if (isset($repeatedTimes[$local->format('H:i')]))
                                                <small class="block">{{ $local->format('P') }}</small>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div>
                            <label for="customer_name" class="mb-1 block text-sm font-medium">Seu nome</label>
                            <input id="customer_name" name="customer_name" type="text" autocomplete="name" maxlength="255" required class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        </div>

                        <div>
                            <label for="phone" class="mb-1 block text-sm font-medium">Telefone com DDD</label>
                            <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="20" required aria-describedby="phone-use" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                            <p id="phone-use" class="mt-1 text-xs text-gray-600">A barbearia usa seu nome e telefone para identificar a reserva e entrar em contato sobre o atendimento.</p>
                        </div>

                        <button type="submit" class="w-full rounded-lg bg-brand-600 px-4 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-700 motion-reduce:transition-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                            Reservar horário
                        </button>
                    </form>
                @endif
            </section>
        @endif
        <details id="privacidade" class="scroll-mt-32 rounded-xl bg-white p-5 text-sm ring-1 ring-gray-950/10 lg:col-span-2">
            <summary class="cursor-pointer font-semibold">Privacidade do agendamento</summary>
            <div class="mt-3 space-y-2 text-gray-700">
                <p>{{ $tenant->name }} usa o nome, o telefone e os dados da reserva para organizar o atendimento e falar com você sobre ele.</p>
                <p>Autorizações para WhatsApp e lembretes por e-mail são registradas separadamente e podem ser revogadas.</p>
                <p>
                    Para pedir acesso, correção ou outras informações sobre seus dados, fale com a barbearia
                    @if ($tenant->privacy_contact_email)
                        pelo e-mail <a class="wrap-anywhere underline" href="mailto:{{ rawurlencode($tenant->privacy_contact_email) }}">{{ $tenant->privacy_contact_email }}</a>.
                    @else
                        pelos seus canais oficiais de atendimento.
                    @endif
                </p>
            </div>
        </details>
    </main>
</body>
</html>
