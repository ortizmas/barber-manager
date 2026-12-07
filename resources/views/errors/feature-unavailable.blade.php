<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-canvas text-content antialiased">
    <header class="border-b border-white/10 bg-ink text-white">
        <div class="mx-auto max-w-5xl px-5 py-4 font-semibold sm:px-8">{{ config('app.name') }}</div>
    </header>
    <main class="mx-auto grid max-w-5xl px-5 py-12 sm:px-8 sm:py-20">
        <article class="w-full max-w-xl justify-self-center overflow-hidden rounded-2xl border border-gray-200 bg-surface shadow-sm" aria-labelledby="unavailable-title">
            <div class="h-1 bg-brand-600"></div>
            <div class="p-6 sm:p-9">
                <div class="mb-5 inline-flex size-12 items-center justify-center rounded-xl bg-brand-100 text-brand-800">
                    <x-filament::icon :icon="$icon" class="size-6" />
                </div>
                <h1 id="unavailable-title" class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ $title }}</h1>
                <p class="mt-3 max-w-md leading-relaxed text-muted">{{ $description }}</p>
                @isset($backUrl)
                    <a href="{{ $backUrl }}" class="mt-6 inline-flex min-h-11 items-center justify-center rounded-lg bg-brand-700 px-4 font-semibold text-white hover:bg-brand-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-700">
                        Voltar à visão geral
                    </a>
                @endisset
            </div>
        </article>
    </main>
</body>
</html>
