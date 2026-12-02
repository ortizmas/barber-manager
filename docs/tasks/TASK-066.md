# TASK-066 — Controle de inadimplência

## Status

COMPLETED

## Objetivo

Controlar o acesso das empresas conforme prazo, vigência e pagamento da assinatura SaaS.

## Dependências

Assinaturas, expiração do teste, checkout e confirmação manual ou por webhook.

## Escopo

Ativação explícita por assinatura, prazo de tolerância, acompanhamento no Master,
bloqueio e liberação automáticos em painel e portal público.

## Fora do escopo

Cobrança recorrente, reembolsos, geração automática de novas vigências e notificações.

## Regras de negócio

- O Master pode ativar na contratação ou durante uma assinatura vigente ou programada.
- A tolerância é de três dias por padrão (`SAAS_PAYMENT_GRACE_DAYS`). Na contratação,
  conta a partir do início; na ativação posterior, a partir da data local atual ou do
  início programado, o que ocorrer por último. O prazo não passa do fim da vigência.
- No dia do prazo, sem pagamento confirmado, painel e portal são bloqueados.
- Só quitação confirmada em produção da assinatura vigente libera a cobrança.
  Uma assinatura controlada encerrada ou cancelada precisa de nova vigência.
- O teste vigente permite acesso durante o prazo de teste. Assinaturas legadas começam
  com controle desativado. Trocas de plano herdam a exigência de pagamento da origem.
- A decisão de acesso não altera a situação administrativa da empresa.

## Segurança e autorização

A ativação exige Master ativo com `subscriptions.manage`. A data e o responsável são
persistidos. A validação confere a assinatura no contexto da empresa e utiliza pagamentos
confirmados vinculados a ela.

## Arquivos relevantes

- `app/Services/Subscriptions/SubscriptionBilling.php`
- `app/Actions/Subscriptions/RequireSubscriptionPayment.php`
- `app/Http/Middleware/EnsureTenantContext.php`
- `app/Filament/Resources/Subscriptions/SubscriptionResource.php`
- `database/migrations/2026_12_01_200040_add_payment_control_to_subscriptions.php`
- `tests/Feature/Filament/SubscriptionBillingTest.php`

## Critérios de aceitação

- Ativar, consultar data limite e acompanhar situação pelo painel Master.
- Bloquear no prazo e liberar após quitação da vigência correta.
- Preservar empresas sem controle e recusar quitação do sandbox ou de outro tenant.

## Testes obrigatórios

Validar prazo no fuso local, restauração de acesso, teste vigente, mudança de plano,
isolamento e proteção de Livewire e portal no PostgreSQL.

## Decisões técnicas

O prazo é persistido na ativação e as decisões são calculadas por requisição.
As tentativas de sandbox e produção têm unicidade separada por assinatura. A operação
dispensa processamento em segundo plano. A reversão da migration pode exigir conciliar
tentativas em ambos os ambientes antes de restaurar o índice anterior.

## Resultado

Migration aplicada no PostgreSQL local. Os testes focados passaram com 26 testes e
218 asserções, e a suíte completa passou com 324 testes e 2198 asserções no PostgreSQL.
Laravel Pint, build e `git diff --check` passaram. Os cenários Stripe usaram
confirmações simuladas. A validação externa das tarefas 064 e 065 segue pendente.
