# TASK-065 — Webhooks

## Status

PENDING_VALIDATION

## Objetivo

Atualizar tentativas de Stripe Checkout a partir de notificações autenticadas do provedor.

## Dependências

Stripe Checkout (TASK-064), PostgreSQL e segredo de assinatura do endpoint de testes.

## Escopo

Recepção de eventos de conclusão, confirmação assíncrona e expiração de Checkout. Validação de
assinatura, correlação com a tentativa e registro de recebimentos idempotentes.

## Fora do escopo

Inadimplência, renovação, reembolsos, chargebacks e alterações de vigência.

## Regras de negócio

- O endpoint aceita eventos snapshot assinados com o segredo configurado.
- A assinatura HMAC usa o corpo bruto e aceita diferença de até cinco minutos.
- Sessão, referência local, moeda, valor e ambiente devem corresponder à tentativa.
- O evento e o status são registrados na mesma transação. Reenvios e eventos atrasados
  preservam o estado final.
- Eventos de outros ambientes, tipos ou checkouts são ignorados.

## Segurança e autorização

A rota pública é autenticada pela assinatura Stripe. A exceção de CSRF se limita à rota.
A referência autenticada identifica a empresa e restaura seu contexto antes de gravar.
O histórico registra apenas os identificadores e tipo do evento associados à tentativa.

## Arquivos relevantes

- `app/Http/Controllers/StripeWebhookController.php`
- `app/Services/Payments/StripeWebhookSignature.php`
- `app/Actions/SubscriptionCheckouts/ProcessStripeCheckoutEvent.php`
- `database/migrations/2026_12_01_200039_create_stripe_webhook_receipts_table.php`
- `tests/Feature/Payments/StripeWebhookTest.php`

## Critérios de aceitação

- Webhooks válidos atualizam o pagamento e preservam idempotência e isolamento.
- Assinaturas inválidas e sessões divergentes não alteram estado.
- Uma entrega da Stripe é validada de ponta a ponta em sandbox autorizado.

## Testes obrigatórios

Testar assinatura, expiração, duplicação, ordem dos eventos, divergência de dados e dois tenants
no PostgreSQL. Completar entrega externa em sandbox.

## Decisões técnicas

Configure `STRIPE_WEBHOOK_SECRET` no ambiente local. Na Stripe, configure um destino **Snapshot**
para `POST /webhooks/stripe`, com eventos `checkout.session.completed`,
`checkout.session.async_payment_succeeded` e `checkout.session.expired`. O ambiente selecionado
deve corresponder a `STRIPE_LIVE_MODE`. Use o [guia de webhooks da Stripe](https://docs.stripe.com/webhooks)
para instalar o destino no sandbox. A persistência das transições é compartilhada com a consulta manual.

## Resultado

Endpoint e processamento implementados. A migration foi aplicada no PostgreSQL local.

- Os testes focados passaram com 10 testes e 91 asserções.
- `php artisan test -d memory_limit=256M` passou com 320 testes e 2168 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- A validação com uma entrega real de sandbox aguarda o cadastro do destino Stripe e o segredo do
  endpoint configurado localmente.
