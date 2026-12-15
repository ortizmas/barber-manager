<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Teste grátis — {{ $productName }}</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-canvas text-content antialiased">
    <header class="border-b border-white/10 bg-ink text-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-3 sm:px-8">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3 rounded-lg py-1 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300">
                <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand-400/15 text-sm font-semibold text-brand-300 ring-1 ring-inset ring-brand-300/25">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($productName, 0, 1)) }}</span>
                <span class="truncate text-sm font-semibold sm:text-base">{{ $productName }}</span>
            </a>
            <a href="{{ route('filament.app.auth.login') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold text-white ring-1 ring-inset ring-white/30 transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-300 motion-reduce:transition-none">Entrar</a>
        </div>
    </header>

    <main id="conteudo" class="mx-auto max-w-xl px-5 py-10 sm:px-8 sm:py-14">
        @if (session('signup_email'))
            <section class="rounded-2xl bg-surface p-6 ring-1 ring-black/5 sm:p-8" aria-labelledby="enviado-title" role="status">
                <h1 id="enviado-title" class="text-2xl font-semibold tracking-tight text-ink">Confira o seu e-mail</h1>
                <p class="mt-4 leading-relaxed text-muted">
                    Se os dados puderem ser usados para um novo cadastro, enviaremos para
                    <strong class="text-ink">{{ session('signup_email') }}</strong> um link para confirmar o e-mail e definir a sua senha.
                </p>
                <p class="mt-3 leading-relaxed text-muted">
                    Depois disso, é só entrar no painel. O período de teste de {{ $trialDays }} dias começa hoje.
                </p>
                <p class="mt-3 text-sm leading-relaxed text-muted">
                    Não recebeu? Veja a caixa de spam. Se você já tem conta, use “Esqueci minha senha” na tela de entrada.
                </p>
                <a href="{{ route('filament.app.auth.login') }}" class="mt-6 inline-flex min-h-11 items-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white transition-colors hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300 motion-reduce:transition-none">Ir para a entrada</a>
            </section>
        @else
            <h1 class="text-2xl font-semibold tracking-tight text-ink sm:text-3xl">Teste grátis por {{ $trialDays }} dias</h1>
            <p class="mt-3 leading-relaxed text-muted">
                Cadastre a sua barbearia. Não pedimos cartão. Ao fim do teste, você escolhe um plano para continuar.
            </p>

            @if ($errors->any())
                <div class="mt-6 rounded-lg bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                    <p class="font-semibold">Revise os campos abaixo.</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('signup.store') }}" class="mt-8 space-y-8" novalidate>
                @csrf

                @php
                    $input = 'mt-1.5 block w-full min-h-11 rounded-lg border border-black/15 bg-white px-3 text-base text-ink focus:border-brand-600 focus:outline-2 focus:outline-offset-1 focus:outline-brand-600 sm:text-sm';
                @endphp

                <fieldset class="space-y-4">
                    <legend class="text-sm font-semibold uppercase tracking-wider text-brand-700">Barbearia</legend>
                    <div>
                        <label for="company_name" class="text-sm font-medium text-ink">Nome da barbearia</label>
                        <input id="company_name" name="company_name" type="text" required maxlength="255" autocomplete="organization" value="{{ old('company_name') }}" class="{{ $input }}" @error('company_name') aria-invalid="true" @enderror>
                    </div>
                    <div>
                        <label for="document" class="text-sm font-medium text-ink">CNPJ</label>
                        <input id="document" name="document" type="text" required maxlength="20" inputmode="numeric" placeholder="00.000.000/0000-00" value="{{ old('document') }}" class="{{ $input }}" @error('document') aria-invalid="true" @enderror>
                    </div>
                    <div>
                        <label for="phone" class="text-sm font-medium text-ink">Telefone <span class="font-normal text-muted">(opcional)</span></label>
                        <input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel" placeholder="(11) 99999-9999" value="{{ old('phone') }}" class="{{ $input }}" @error('phone') aria-invalid="true" @enderror>
                    </div>
                </fieldset>

                <fieldset class="space-y-4">
                    <legend class="text-sm font-semibold uppercase tracking-wider text-brand-700">Responsável</legend>
                    <div>
                        <label for="owner_name" class="text-sm font-medium text-ink">Seu nome</label>
                        <input id="owner_name" name="owner_name" type="text" required maxlength="255" autocomplete="name" value="{{ old('owner_name') }}" class="{{ $input }}" @error('owner_name') aria-invalid="true" @enderror>
                    </div>
                    <div>
                        <label for="email" class="text-sm font-medium text-ink">E-mail</label>
                        <input id="email" name="email" type="email" required maxlength="255" autocomplete="email" value="{{ old('email') }}" class="{{ $input }}" @error('email') aria-invalid="true" @enderror>
                        <p class="mt-1.5 text-sm text-muted">Você vai receber um link neste e-mail para definir a sua senha.</p>
                    </div>
                </fieldset>

                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-brand-600 px-5 text-sm font-semibold text-white transition-colors hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-300 motion-reduce:transition-none">
                    Criar conta e começar o teste
                </button>
            </form>
        @endif
    </main>
</body>
</html>
