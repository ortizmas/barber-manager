# TASK-064 — Integração com gateway de pagamento

## Status

PENDING_VALIDATION

## Objetivo

Emitir e acompanhar cobranças avulsas de um período de assinatura SaaS pelo Stripe Checkout.

## Dependências

Assinaturas SaaS, painel Master e credencial de testes do Stripe para validação externa.

## Escopo

Criação de link hospedado por assinatura, consulta do pagamento, recuperação ou expiração de link e histórico local por tentativa.

## Fora do escopo

Webhooks (TASK-065), inadimplência (TASK-066), cobrança recorrente, Pix, reembolso e mudanças de vigência por pagamento.

## Regras de negócio

- O preço contratado em BRL é enviado em centavos inteiros. O meio habilitado é cartão.
- O sistema reusa tentativas pendentes e o Stripe recebe uma chave de idempotência estável.
- Um novo link só pode ser criado após expiração confirmada no gateway. Pagamentos confirmados permanecem no histórico.
- A confirmação manual decorre de consulta autenticada à Stripe, com conferência da referência, moeda, valor e ambiente. A TASK-065 integra a confirmação por webhook assinado.
- Uma tentativa sem resposta pode ser reenviada com a mesma chave por até 23 horas. Depois disso, localize a referência no painel Stripe e use **Vincular sessão Stripe** para recuperar o link ou o status pela API.
- Cancelar ou trocar imediatamente uma assinatura com cobrança em aberto exige resolver a tentativa ou expirar seu link.

## Segurança e autorização

A gestão exige Master ativo com `subscriptions.manage`. O vínculo com a assinatura tem FK composta.
O checkout é hospedado pela Stripe. A URL do link é criptografada na persistência.
O retorno público é informativo e não altera o estado da cobrança.

## Arquivos relevantes

- `app/Actions/SubscriptionCheckouts/ManageSubscriptionCheckout.php`
- `app/Services/Payments/StripeCheckout.php`
- `app/Models/SubscriptionCheckout.php`
- `database/migrations/2026_12_01_200038_create_subscription_checkouts_table.php`
- `tests/Feature/Filament/SubscriptionCheckoutTest.php`

## Critérios de aceitação

- Gerar, consultar e expirar um link por assinatura com valor compatível.
- Bloquear acessos indevidos, duplicação, divergências de retorno e cancelamento com link em aberto.
- Validar o contrato HTTP em testes locais e completar uma operação no Stripe em modo de teste.

## Testes obrigatórios

Executar testes de integração simulados no PostgreSQL, incluindo idempotência após falha,
consulta de pagamento, isolamento e retorno público. Validar em modo de teste com credencial autorizada.

## Decisões técnicas

O gateway inicia desativado. No ambiente local, configure `APP_URL`,
`STRIPE_CHECKOUT_ENABLED=true`, `STRIPE_LIVE_MODE=false` e uma chave de teste em `STRIPE_SECRET`.
Use uma assinatura de teste em ambiente de desenvolvimento. Em **Master → Comercialização → Assinaturas SaaS**, abra as ações **Stripe**, gere o link, conclua
o pagamento de teste hospedado e consulte o status no painel. Consulte a
[API Stripe Checkout](https://docs.stripe.com/api/checkout/sessions/create) e as
[regras de idempotência](https://docs.stripe.com/api/idempotent_requests).

## Resultado

Checkout, consulta, recuperação e expiração implementados. A migration foi aplicada no PostgreSQL local.

- Os testes focados com HTTP simulado passaram com 14 testes e 130 asserções.
- `php artisan test -d memory_limit=256M` passou com 316 testes e 2124 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
- A execução ponta a ponta no sandbox está pendente de credencial Stripe de teste configurada
  localmente e autorização para realizar a operação de validação.
