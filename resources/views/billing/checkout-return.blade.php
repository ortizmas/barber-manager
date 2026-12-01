<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Pagamento da assinatura</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-slate-100 px-4 py-12 text-slate-900">
    <main class="mx-auto max-w-xl rounded-xl bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-semibold">Pagamento da assinatura</h1>
        <p class="mt-3">A administração verifica o status do pagamento diretamente com o provedor.</p>
        <a href="{{ route('home') }}" class="mt-6 inline-block rounded-md px-3 py-2 font-medium underline">Voltar ao início</a>
    </main>
</body>
</html>
