<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agendar horário — {{ $tenant->name }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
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

    <main id="conteudo" tabindex="-1" class="mx-auto grid max-w-5xl scroll-mt-32 gap-6 px-4 py-5 sm:px-8 sm:py-8 lg:grid-cols-[minmax(0,1.12fr)_minmax(0,1fr)]">
        <section class="grid overflow-hidden rounded-2xl bg-brand-900 text-white sm:grid-cols-[1fr_0.85fr] lg:col-span-2" aria-labelledby="portal-title">
            <div class="flex flex-col justify-center px-6 py-8 sm:px-9 sm:py-10">
                <h1 id="portal-title" class="wrap-anywhere text-3xl font-semibold tracking-tight sm:text-5xl">{{ $tenant->name }}</h1>
                <p class="mt-3 max-w-sm text-sm leading-relaxed text-brand-100 sm:text-base">Escolha seu profissional, veja os serviços e agende um horário.</p>
                <a href="#agendamento" class="mt-5 inline-flex min-h-11 w-fit items-center rounded-lg bg-white px-4 text-sm font-semibold text-brand-900 hover:bg-brand-100 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300">Escolher atendimento</a>
            </div>
            <img src="{{ asset('images/booking-barber-chair.webp') }}" alt="" width="960" height="541"
                 class="h-40 w-full object-cover object-center sm:h-full sm:min-h-60">
        </section>

        @if (session('booking-confirmation-due.tenant_id') === $tenant->id)
            <div role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 lg:col-span-2">
                <p class="font-semibold">Aguardando confirmação</p>
                <p>Confirme até {{ session('booking-confirmation-due.label') }} (horário da barbearia).</p>
            </div>
        @elseif (session('booking-created') && ! session()->has('booking-confirmation-due'))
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

        <section id="agendamento" @class([
            'scroll-mt-32 self-start rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/10 sm:p-7',
            'lg:col-span-2' => $selection === [],
        ]) aria-labelledby="selection-title">
            <h2 id="selection-title" class="text-xl font-semibold">Escolha o atendimento</h2>

            @if ($branches->isEmpty() || $services->isEmpty() || $professionals->isEmpty())
                <p class="mt-3 text-sm text-gray-600">Ainda não há atendimentos disponíveis para reserva online.</p>
            @else
                <form method="GET" action="{{ route('public-booking.show', ['tenant' => $tenant]) }}#horarios" data-booking-catalogue class="mt-5 space-y-6">
                    <fieldset class="min-w-0">
                        <legend class="text-sm font-semibold">Profissional</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach ($professionals as $professional)
                                <label class="min-w-0">
                                    <input type="radio" name="professional_id" value="{{ $professional->id }}" required
                                           class="peer sr-only" data-services="{{ implode(',', $professional->services->modelKeys()) }}"
                                           @checked(($selection['professional_id'] ?? null) == $professional->id)>
                                    <span class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border border-gray-300 p-2.5 text-sm font-medium hover:border-brand-600 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-600 peer-focus-visible:ring-offset-2">
                                        <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-100 text-brand-800">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($professional->name, 0, 1)) }}</span>
                                        <span class="min-w-0 wrap-anywhere">{{ $professional->name }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset class="min-w-0">
                        <legend class="text-sm font-semibold">Serviço</legend>
                        <div data-service-search-controls class="mt-2" hidden>
                            <label for="service-search" class="mb-1 block text-sm font-medium">Buscar serviço</label>
                            <input id="service-search" type="search" autocomplete="off" placeholder="Ex.: corte ou barba"
                                   data-service-search aria-controls="booking-services"
                                   class="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        </div>
                        <p class="mt-1 text-sm text-muted" data-service-help aria-live="polite" hidden></p>
                        <div id="booking-services" @class(['mt-2 grid gap-2', 'lg:grid-cols-2' => $selection === []])>
                            @foreach ($services as $service)
                                <label data-service-option="{{ $service->name }}" class="min-w-0">
                                    <input type="radio" name="service_id" value="{{ $service->id }}" required
                                           class="peer sr-only" @checked(($selection['service_id'] ?? null) == $service->id)>
                                    <span class="flex min-h-14 cursor-pointer flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-xl border border-gray-300 px-3 py-2.5 text-sm hover:border-brand-600 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-600 peer-focus-visible:ring-offset-2">
                                        <span class="min-w-0 wrap-anywhere font-semibold">{{ $service->name }}</span>
                                        <span class="text-brand-800">{{ Illuminate\Support\Number::currency($service->price, in: $tenant->currency, locale: 'pt_BR') }} · {{ $service->duration_minutes }} min</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <button type="button" data-service-toggle aria-controls="booking-services" hidden
                                class="mt-2 min-h-11 rounded-lg px-3 text-sm font-semibold text-brand-800 hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-brand-600">
                            Ver todos os serviços
                        </button>
                    </fieldset>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="min-w-0">
                            <label for="branch_id" class="mb-1 block text-sm font-medium">Unidade</label>
                            <select id="branch_id" name="branch_id" required class="min-h-11 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                                <option value="">Selecione a unidade</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected(($selection['branch_id'] ?? ($branches->count() === 1 ? $branch->id : null)) == $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label for="date" class="mb-1 block text-sm font-medium">Data</label>
                            <input id="date" name="date" type="date" value="{{ $selection['date'] ?? $today }}" min="{{ $today }}" required class="min-h-11 min-w-0 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                        </div>
                    </div>

                    <p role="status" class="text-sm text-muted" data-booking-search-notice hidden>Busque horários para a nova seleção.</p>
                    <button type="submit" class="min-h-11 w-full rounded-lg bg-brand-600 px-4 py-3 text-sm font-semibold text-white transition-colors hover:bg-brand-700 motion-reduce:transition-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Buscar horários
                    </button>
                </form>
            @endif
        </section>

        @if ($selection !== [])
            <section id="horarios" class="scroll-mt-32 self-start rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/10 sm:p-7" aria-labelledby="slots-title">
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
                                    <label>
                                        <input type="radio" class="peer sr-only" name="starts_at" value="{{ $slot['starts_at']->toIso8601String() }}" required @checked(old('starts_at') === $slot['starts_at']->toIso8601String())>
                                        <span class="grid min-h-11 cursor-pointer place-content-center rounded-lg border border-gray-300 px-2 py-2.5 text-center text-sm font-semibold hover:bg-brand-50 peer-checked:border-brand-600 peer-checked:bg-brand-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-600 peer-focus-visible:ring-offset-2">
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
                            @if ($tenant->public_booking_confirmation_minutes !== null)
                                <label class="mt-3 flex min-h-11 cursor-pointer items-center gap-2 text-sm">
                                    <input name="whatsapp_consent" type="checkbox" value="1" class="size-4 shrink-0 rounded border-gray-400 accent-brand-700">
                                    <span>Autorizo a barbearia a entrar em contato pelo WhatsApp sobre meus agendamentos.</span>
                                </label>
                            @endif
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
