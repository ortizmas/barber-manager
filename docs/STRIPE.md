# Configuração do Stripe

Este guia mostra como configurar a conta Stripe para a cobrança das assinaturas SaaS
([TASK-064](tasks/TASK-064.md), [TASK-065](tasks/TASK-065.md)). Comece sempre pelo sandbox e só
passe para o modo live depois de validar o fluxo de ponta a ponta.

## 1. Como o sistema usa o Stripe

- **Stripe Checkout** em modo `payment` (pagamento avulso), só cartão, em **BRL**
  (`app/Services/Payments/StripeCheckout.php`).
- O link é gerado pelo Master em `/admin` → **Assinaturas** → menu **Stripe**.
- O pagamento é confirmado por **webhook** em `POST /webhooks/stripe`
  (`app/Http/Controllers/StripeWebhookController.php`), com verificação da assinatura
  (`app/Services/Payments/StripeWebhookSignature.php`) e idempotência por evento.
- Eventos tratados: `checkout.session.completed`, `checkout.session.async_payment_succeeded` e
  `checkout.session.expired`. Os demais são ignorados.
- Versão da API usada nas chamadas: `2026-11-18.endive`.

Variáveis (`config/stripe.php`):

| Variável | Valor |
|---|---|
| `STRIPE_CHECKOUT_ENABLED` | `true` para exibir o menu Stripe e permitir gerar links |
| `STRIPE_LIVE_MODE` | `false` no sandbox, `true` em produção real |
| `STRIPE_SECRET` | Chave da API: `rk_test_`/`sk_test_` ou `rk_live_`/`sk_live_` |
| `STRIPE_WEBHOOK_SECRET` | Segredo de assinatura do destino do webhook (`whsec_...`) |

> O prefixo da chave tem que bater com `STRIPE_LIVE_MODE`. Uma chave `_live_` com
> `STRIPE_LIVE_MODE=false` (ou o contrário) deixa o checkout desligado. Eventos de outro modo são
> ignorados pelo webhook.

## 2. Passo a passo no sandbox

### 2.1 Entrar no sandbox

No [dashboard](https://dashboard.stripe.com/), use o seletor de conta no canto superior esquerdo e
abra um **Sandbox** (ou ligue o modo de teste). Os passos 2.2 a 2.5 são feitos nele.

### 2.2 Criar a chave da API

**Desenvolvedores → Chaves de API**. Use uma destas:

- **Chave restrita (recomendada):** "Criar chave restrita", nome `barber-manager`, permissão
  **Checkout Sessions: Gravação** e o resto como "Nenhum". Começa com `rk_test_`.
- **Chave secreta padrão:** a `sk_test_...` exibida na página.

O sistema aceita as duas. Se a chave restrita for recusada ao gerar o link, use a secreta.

### 2.3 Cadastrar o webhook

**Desenvolvedores → Webhooks → Adicionar destino**:

| Campo | Valor |
|---|---|
| Eventos de | Sua conta |
| Versão da API | A mais recente (o código usa `2026-11-18.endive`) |
| Estilo de payload | **Snapshot** |
| Eventos | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.expired` |
| Tipo de destino | Endpoint de webhook |
| URL | `https://agenda.flexcodlabs.cloud/webhooks/stripe` |

Depois de criar, abra o destino e revele o **Segredo de assinatura** (`whsec_...`).

### 2.4 Configurar as variáveis no Coolify

**Barber Manager → production → aplicação → Environment Variables**:

```dotenv
STRIPE_CHECKOUT_ENABLED=true
STRIPE_LIVE_MODE=false
STRIPE_SECRET=rk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...
```

Salve e faça **Redeploy** para o Laravel recarregar a configuração. Ver
[DEPLOY_COOLIFY.md](DEPLOY_COOLIFY.md).

### 2.5 Testar de ponta a ponta

1. Em `/admin` → **Assinaturas**, o menu **Stripe** aparece em cada linha (só aparece com o
   checkout habilitado e a chave válida para o modo).
2. **Gerar link Stripe** e depois **Abrir link Stripe**.
3. Pague com o cartão de teste `4242 4242 4242 4242`, qualquer data futura e qualquer CVC.
4. A coluna **Pagamento** deve passar para **Pago**. Em **Desenvolvedores → Webhooks → (destino)**, a
   entrega deve aparecer com status 204.
5. Se a coluna não mudar, use **Consultar pagamento** e confira as entregas do webhook.

Outras ações do menu: **Expirar link** cancela um link aberto e **Vincular sessão Stripe** recupera
um checkout que ficou em "Aguardando link" informando o ID `cs_test_...` da sessão.

## 3. Teste local (opcional)

O Stripe não alcança `localhost`, então use o [Stripe CLI](https://docs.stripe.com/stripe-cli):

```bash
stripe login
stripe listen --forward-to http://localhost:8080/webhooks/stripe
```

Troque a porta se não estiver usando o Docker local ([DOCKER_LOCAL.md](DOCKER_LOCAL.md)). O comando
mostra um `whsec_...` próprio. Coloque esse valor e a chave de teste junto com
`STRIPE_CHECKOUT_ENABLED=true` e `STRIPE_LIVE_MODE=false`:

- **Docker local:** no `.env.docker` (o contêiner não lê o `.env`). Depois rode
  `docker compose up -d --force-recreate`, porque o `env_file` só é lido na criação do contêiner e
  o entrypoint faz `config:cache` na subida.
- **`composer dev`:** no `.env`, seguido de `php artisan config:clear`.

Para conferir: `php artisan tinker --execute="dump(app(\App\Services\Payments\StripeCheckout::class)->isEnabled());"`
(no Docker, prefixe com `docker compose exec app`) deve mostrar `true`.

## 4. Passar para produção (modo live)

1. Ative a conta em **Configurações → Ativar pagamentos** (dados da empresa e conta bancária).
2. Em **Configurações → Marca**, ajuste logo e cores da página de checkout.
3. Saia do sandbox e repita 2.2 e 2.3 no modo live. A chave (`rk_live_`/`sk_live_`) e o
   `whsec_` serão diferentes.
4. No Coolify, troque para `STRIPE_LIVE_MODE=true` com as credenciais live e faça redeploy.
5. Links gerados no sandbox não valem no live. Gere novos links para as assinaturas pendentes.

## 5. Problemas comuns

| Sintoma | Causa provável |
|---|---|
| Menu **Stripe** não aparece | `STRIPE_CHECKOUT_ENABLED` não está `true`, a chave não bate com o modo, variáveis no arquivo errado (Docker usa `.env.docker`) ou faltou recriar/redeploy |
| Menu aparece sem **Gerar link Stripe** | A assinatura não está Ativa/Agendada ou já tem um link aberto |
| "Não foi possível confirmar a operação com o gateway" | Chave sem permissão, chave errada, parâmetro recusado ou Stripe indisponível. O motivo fica no log do Laravel (`Stripe recusou a requisição.`) e em **Workbench → Logs** no dashboard |
| Pagamento feito, mas a assinatura segue "Aguardando pagamento" | O webhook não chegou ou foi recusado. Veja as entregas do evento em **Workbench → Eventos**. **Stripe → Consultar pagamento** confirma pela API sem depender do webhook |
| Webhook responde 503 | `STRIPE_WEBHOOK_SECRET` vazio ou sem o prefixo `whsec_` |
| Webhook responde 400 "Assinatura Stripe inválida" | Segredo de outro destino/modo (no teste local, use o `whsec_` mostrado pelo `stripe listen`, não o do destino do dashboard) ou relógio do servidor fora de sincronia |
| Webhook 204 mas pagamento não muda | Evento de outro modo (test × live) ou destino sem os três eventos |
| Webhook responde 422 | Valor, moeda ou referência da sessão não batem com a tentativa registrada |

Referências: [webhooks da Stripe](https://docs.stripe.com/webhooks),
[destinos de eventos](https://docs.stripe.com/workbench/event-destinations).
