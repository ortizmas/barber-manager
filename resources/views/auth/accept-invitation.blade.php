<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Definir senha — {{ config('app.name') }}</title>
    @fonts
    @vite('resources/css/app.css')
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: var(--color-canvas);
            color: var(--color-content);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border-radius: 12px;
            padding: 32px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .08);
        }
        h1 { margin: 0 0 8px; font-size: 22px; }
        p.lead { margin: 0 0 24px; font-size: 14px; line-height: 1.5; color: #52606d; }
        label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 600; }
        input[type="text"], input[type="email"], input[type="password"] {
            width: 100%;
            padding: 10px 12px;
            margin-bottom: 16px;
            border: 1px solid #cbd2d9;
            border-radius: 8px;
            font-size: 14px;
        }
        input:focus { outline: 2px solid var(--color-brand-600); outline-offset: 1px; border-color: var(--color-brand-600); }
        button {
            width: 100%;
            padding: 11px 16px;
            border: 0;
            border-radius: 8px;
            background: var(--color-brand-600);
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover { background: var(--color-brand-700); }
        .errors {
            margin-bottom: 16px;
            padding: 12px 14px;
            border-radius: 8px;
            background: #fdecec;
            color: #9b1c1c;
            font-size: 13px;
        }
        .errors ul { margin: 0; padding-left: 18px; }
        .muted { margin-top: 20px; font-size: 12px; color: #7b8794; text-align: center; }
    </style>
</head>
<body>
    <main class="card">
        <h1>Definir senha de acesso</h1>
        <p class="lead">
            Olá, {{ $user->name }}. Defina a senha para administrar
            @if ($tenant !== null)
                a empresa <strong>{{ $tenant->name }}</strong>.
            @else
                sua empresa.
            @endif
        </p>

        @if ($errors->any())
            <div class="errors">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $action }}">
            @csrf

            <label for="name">Seu nome</label>
            <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required autofocus>

            <label for="password">Nova senha</label>
            <input id="password" type="password" name="password" required autocomplete="new-password">

            <label for="password_confirmation">Confirmar senha</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">

            <button type="submit">Definir senha</button>
        </form>

        <p class="muted">A senha deve ter no mínimo 8 caracteres.</p>
    </main>
</body>
</html>
