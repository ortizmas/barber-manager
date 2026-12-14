# TASK-091 — Rastreamento de erros em produção

## Status

COMPLETED — publicado na `main` (`f02f231`) e validado em produção em 2026-12-14.

## Objetivo

Capturar exceções e lentidão em produção antes do primeiro cliente.

## Dependências

TASK-087.

## Escopo

- Escolher o serviço (Laravel Nightwatch, Sentry ou equivalente) e registrar a escolha.
- Configurar o envio apenas em produção, com tenant e usuário como contexto por ID.
- Revisar que a redação de logs do APPSEC também vale para o serviço.

## Fora do escopo

Painéis de métricas de negócio.

## Regras de negócio

Instalar dependência só com justificativa registrada. Serviço pago exige autorização do usuário.

## Segurança e autorização

Não enviar nomes, telefones, e-mails, tokens ou corpo de requisições. Contexto apenas por IDs.

## Arquivos relevantes

- `bootstrap/app.php`
- `config/logging.php`
- `.env.example`
- `docs/INFRASTRUCTURE.md`

## Critérios de aceitação

- Uma exceção de teste em ambiente publicado aparece no serviço com tenant e usuário por ID.
- Nenhum dado pessoal aparece no evento enviado.

## Testes obrigatórios

Teste automatizado do filtro de dados sensíveis e validação manual no ambiente publicado.

## Origem

Revisão de escopo de 2026-12-08.

## Decisões técnicas

Sentry, plano gratuito, conforme o [ADR-007](../decisions/ADR-007-error-tracking.md), aceito em 2026-12-14. A
dependência `sentry/sentry-laravel` ^4.31 é a única nova. O DSN só vale com `APP_ENV=production`.
`App\Support\Monitoring\ErrorTrackingScrubber` filtra eventos, transações e breadcrumbs antes do
envio. A redação de links do APPSEC foi aplicada aos eventos e o `docker/php.ini` passou a omitir os
argumentos das funções nos rastros de exceção.

## Resultado

Implementado em `config/sentry.php`, `bootstrap/app.php`, `app/Support/Monitoring/ErrorTrackingScrubber.php`,
`docker/php.ini` e `.env.example`. Os 8 testes de `tests/Feature/Monitoring/ErrorTrackingScrubberTest.php`
passaram, incluindo uma exceção reportada de ponta a ponta com transporte falso. A suíte completa passou
com 402 testes e 2.984 asserções. Pint e checagem do diff passaram.

### Validação manual em produção

1. Criar o projeto no Sentry (plataforma Laravel, região UE) e copiar o DSN.
2. No Coolify, definir `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT=production` e
   `SENTRY_TRACES_SAMPLE_RATE=0.1`, e publicar.
3. No terminal do contêiner da aplicação no Coolify, trocar `1` pelo ID de um usuário de empresa:

```bash
php artisan tinker --execute '$u = App\Models\User::find(1); Illuminate\Support\Facades\Auth::setUser($u); app(App\Support\Tenancy\TenantContext::class)->set($u->tenant); report(new RuntimeException("Teste TASK-091"));'
```

4. No Sentry, conferir que o evento "Teste TASK-091" mostra o usuário só com ID, a tag `tenant_id`
   e nenhum nome, e-mail, telefone ou IP.

Validado em 2026-12-14: o evento "Teste TASK-091" chegou ao Sentry (região UE) com `environment`
production, usuário apenas com `id` 2 e tag `tenant_id` 1, sem nome, e-mail, telefone ou IP. O
Sentry mostrou uma geografia (Chipre) deduzida do IP do servidor que enviou o evento, não de uma
pessoa. Para não guardar nem isso, ligar *Prevent Storing of IP Addresses* nas configurações de
segurança do projeto no Sentry.
