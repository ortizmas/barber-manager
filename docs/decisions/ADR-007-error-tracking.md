# ADR-007 — Rastreamento de erros em produção: Sentry

- **Status:** Aceito em 2026-12-14 pelo responsável pelo produto
- **Data:** 2026-12-13
- **Relacionados:** [TASK-091](../tasks/TASK-091.md), [INFRASTRUCTURE.md](../INFRASTRUCTURE.md),
  [ADR-006](ADR-006-hosting.md)

## Contexto

Antes do primeiro cliente precisamos saber quando uma exceção ou uma lentidão acontece em produção,
sem depender de alguém abrir o log do contêiner. O serviço não pode receber nomes, telefones,
e-mails, tokens ou corpo de requisições (LGPD). Contexto apenas por ID de usuário e de empresa.

Preços conferidos em 2026-12-13 nas páginas oficiais, sujeitos a mudança.

## Opções

| Opção | Plano gratuito | Prós | Contras |
|---|---|---|---|
| **Sentry** (`sentry/sentry-laravel`) | 5 mil erros/mês, 1 usuário | Roda dentro do app, sem processo extra; região de dados na UE; filtro `before_send` para remover dados; padrão de mercado | Lentidão só por amostragem de transações |
| Laravel Nightwatch (`laravel/nightwatch`) | 300 mil eventos/mês, 14 dias | Feito para Laravel; mostra lentidão de rotas, consultas e jobs | Exige um processo agente sempre ativo (mais um contêiner no Coolify); envia nome e e-mail do usuário por padrão |
| GlitchTip auto-hospedado | Sem custo de licença | Compatível com o SDK do Sentry; dados na própria VPS | Consome memória da VPS KVM 2 e exige manutenção |

## Decisão

Sentry, plano gratuito Developer, com projeto criado na região da UE. Nenhum custo agora. Passar ao
plano pago exige autorização do responsável pelo produto.

A dependência `sentry/sentry-laravel` (^4.31) é a única nova. Ela é justificada pela TASK-091.

## Consequências

- O envio só existe com `APP_ENV=production` e `SENTRY_LARAVEL_DSN` definido no Coolify.
- `App\Support\Monitoring\ErrorTrackingScrubber` é o último filtro: deixa usuário e empresa por ID,
  método e caminho da requisição (com tokens redigidos) e limpa e-mails, telefones, CPF/CNPJ, tokens
  e os valores de SQL das mensagens de exceção.
- Logs, métricas, breadcrumbs de log, de cache e de chamadas HTTP externas não são enviados.
- Nomes de pessoas não são detectáveis automaticamente em texto livre: mensagens de exceção do
  código não devem conter nomes.
- Se o Sentry for trocado, o SDK compatível (GlitchTip) aproveita a mesma configuração.
