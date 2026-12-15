<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $productName }} — gestão para barbearias</title>
    <meta name="description" content="Agenda, portal de agendamento, financeiro, estoque e fidelidade da sua barbearia em um só lugar.">
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-canvas text-content antialiased">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:z-30 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-3 focus:text-brand-800">
        Ir para o conteúdo
    </a>

    <header class="sticky top-0 z-20 border-b border-white/10 bg-ink text-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-3 sm:px-8">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3 rounded-lg py-1 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300">
                <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand-400/15 text-sm font-semibold text-brand-300 ring-1 ring-inset ring-brand-300/25">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($productName, 0, 1)) }}</span>
                <span class="truncate text-sm font-semibold sm:text-base">{{ $productName }}</span>
            </a>

            <nav aria-label="Navegação principal" class="flex shrink-0 items-center gap-1 text-sm sm:gap-2">
                <a href="#recursos" class="hidden min-h-11 items-center rounded-lg px-3 font-medium text-brand-100 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-300 motion-reduce:transition-none sm:inline-flex">Recursos</a>
                <a href="#planos" class="hidden min-h-11 items-center rounded-lg px-3 font-medium text-brand-100 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-300 motion-reduce:transition-none sm:inline-flex">Planos</a>
                <a href="{{ route('filament.app.auth.login') }}" class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-4 font-semibold text-white transition-colors hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-300 motion-reduce:transition-none">Entrar</a>
            </nav>
        </div>
    </header>

    <main id="conteudo" tabindex="-1">
        @if (session('status'))
            <div class="bg-brand-100 text-brand-900" role="status">
                <p class="mx-auto max-w-6xl px-5 py-3 text-sm font-medium sm:px-8">{{ session('status') }}</p>
            </div>
        @endif

        <section class="bg-linear-to-br from-ink to-brand-900 text-white" aria-labelledby="hero-title">
            <div class="mx-auto grid max-w-6xl gap-10 px-5 py-14 sm:px-8 sm:py-20 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-brand-300">Gestão para barbearias</p>
                    <h1 id="hero-title" class="mt-3 text-3xl font-semibold tracking-tight text-balance sm:text-5xl">
                        Agenda cheia, caixa em dia e clientes voltando.
                    </h1>
                    <p class="mt-5 max-w-xl text-base leading-relaxed text-brand-100 sm:text-lg">
                        O {{ $productName }} reúne agendamentos, portal para o cliente marcar horário, financeiro,
                        comissões, estoque e fidelidade em um só painel, para uma ou várias unidades.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        @if ($signupEnabled)
                            <a href="{{ route('signup.show') }}" class="inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white transition-colors hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300 motion-reduce:transition-none">Testar grátis por {{ $trialDays }} dias</a>
                        @endif
                        <a href="#planos" class="inline-flex min-h-11 items-center rounded-lg bg-white px-5 text-sm font-semibold text-brand-900 transition-colors hover:bg-brand-100 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300 motion-reduce:transition-none">Ver planos</a>
                        <a href="{{ route('filament.app.auth.login') }}" class="inline-flex min-h-11 items-center rounded-lg px-5 text-sm font-semibold text-white ring-1 ring-inset ring-white/30 transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300 motion-reduce:transition-none">Acessar o painel</a>
                    </div>
                </div>
                <img src="{{ asset('images/booking-barber-chair.webp') }}" alt="" width="960" height="541"
                     class="hidden aspect-video w-full rounded-2xl object-cover ring-1 ring-white/10 lg:block">
            </div>
        </section>

        <section id="recursos" class="scroll-mt-20" aria-labelledby="recursos-title">
            <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 sm:py-20">
                <h2 id="recursos-title" class="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Tudo o que a barbearia usa no dia a dia</h2>
                <p class="mt-3 max-w-2xl text-muted">Cada pessoa da equipe acessa só o que o seu perfil permite.</p>

                <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        ['Agenda', 'Horários por profissional e unidade, bloqueios de agenda e confirmação das reservas.'],
                        ['Portal de agendamento', 'Um link próprio da barbearia para o cliente escolher profissional, serviço e horário.'],
                        ['Financeiro e comissões', 'Contas a pagar e receber, formas de pagamento, comissões e relatórios.'],
                        ['Estoque e vendas', 'Produtos, fornecedores, compras, vendas e movimentações de estoque.'],
                        ['Fidelidade', 'Programa de pontos, cupons e clube de assinatura para os clientes.'],
                        ['Várias unidades', 'Equipe, serviços e agenda separados por unidade, no mesmo cadastro da empresa.'],
                    ] as [$title, $text])
                        <li class="rounded-xl bg-surface p-6 ring-1 ring-black/5">
                            <h3 class="font-semibold text-ink">{{ $title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-muted">{{ $text }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section id="planos" class="scroll-mt-20 border-t border-black/5 bg-surface" aria-labelledby="planos-title">
            <div class="mx-auto max-w-6xl px-5 py-14 sm:px-8 sm:py-20">
                <h2 id="planos-title" class="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Planos</h2>
                <p class="mt-3 max-w-2xl text-muted">Valores em reais, cobrados por período.@if ($signupEnabled) Comece com {{ $trialDays }} dias de teste grátis, sem cartão, e escolha o plano ao fim do teste.@endif</p>
                @if ($signupEnabled)
                    <a href="{{ route('signup.show') }}" class="mt-6 inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white transition-colors hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300 motion-reduce:transition-none">Criar conta grátis</a>
                @endif

                @if ($plans->isEmpty())
                    <p class="mt-10 rounded-xl bg-canvas p-6 text-muted">Os planos ainda não estão disponíveis. Volte em breve.</p>
                @else
                    <ul class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($plans as $plan)
                            @php
                                $disabled = $plan->disabled_features ?? [];
                                $limits = [
                                    'Unidades' => $plan->max_branches,
                                    'Profissionais' => $plan->max_professionals,
                                    'Usuários' => $plan->max_users,
                                ];
                            @endphp
                            <li class="flex flex-col rounded-2xl bg-canvas p-6 ring-1 ring-black/5 sm:p-8" data-plan>
                                <h3 class="text-lg font-semibold text-ink">{{ $plan->name }}</h3>
                                <p class="mt-4 flex items-baseline gap-1">
                                    <span class="text-3xl font-semibold tracking-tight text-ink">{{ \Illuminate\Support\Number::currency($plan->price, in: \App\Models\Plan::CURRENCY, locale: 'pt_BR') }}</span>
                                    <span class="text-sm text-muted">/ {{ \Illuminate\Support\Str::lower($plan->billing_interval->getLabel()) }}</span>
                                </p>
                                @if (filled($plan->description))
                                    <p class="mt-4 text-sm leading-relaxed text-muted">{{ $plan->description }}</p>
                                @endif

                                <dl class="mt-6 grid grid-cols-3 gap-2 text-center text-sm">
                                    @foreach ($limits as $label => $limit)
                                        <div class="rounded-lg bg-surface px-2 py-3">
                                            <dt class="text-xs text-muted">{{ $label }}</dt>
                                            <dd class="mt-1 font-semibold text-ink">{{ $limit === null ? 'Sem limite' : $limit }}</dd>
                                        </div>
                                    @endforeach
                                </dl>

                                <ul class="mt-6 space-y-2 text-sm">
                                    <li class="flex gap-2"><span aria-hidden="true" class="text-brand-600">✓</span> Agenda, cadastros e financeiro</li>
                                    @foreach ($features as $feature)
                                        @if (in_array($feature->value, $disabled, true))
                                            <li class="flex gap-2 text-muted"><span aria-hidden="true">–</span> <span><span class="sr-only">Não inclui: </span>{{ $feature->getLabel() }}</span></li>
                                        @else
                                            <li class="flex gap-2"><span aria-hidden="true" class="text-brand-600">✓</span> {{ $feature->getLabel() }}</li>
                                        @endif
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    </main>

    <footer class="bg-ink text-sm text-brand-100">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-8 sm:flex-row sm:items-center sm:justify-between sm:px-8">
            <p>© {{ now()->year }} {{ $productName }}</p>
            <a href="{{ route('filament.app.auth.login') }}" class="font-medium text-white underline-offset-4 hover:underline">Entrar no painel</a>
        </div>
    </footer>
</body>
</html>
