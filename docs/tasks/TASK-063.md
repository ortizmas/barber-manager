# TASK-063 — Upgrade e downgrade

## Status

COMPLETED

## Objetivo

Trocar o plano de uma assinatura SaaS com vigência controlada e histórico no painel Master.

## Dependências

Planos, assinaturas, escopo de tenant, regras comerciais e permissões do painel Master.

## Escopo

Troca de plano imediata ou no vencimento. Registro do plano de origem e de destino, motivo,
responsável e preço contratado. Consulta do histórico no painel Master.

## Fora do escopo

Cobrança, cálculo proporcional, estorno, gateway, renovação automática e autoatendimento.

## Regras de negócio

- A origem deve estar vigente e o destino deve ser um plano ativo diferente.
- Na troca imediata, a vigência antiga é encerrada na data local atual e a nova inicia nessa data.
- Na troca no vencimento, a origem vigora até o prazo registrado. A nova começa nessa data.
- A nova data final usa a periodicidade do plano de destino.
- Uma troca futura em aberto pode ser cancelada pelo cadastro de assinaturas antes de programar outra.
- Tanto os termos da origem quanto os do destino são preservados. As regras da nova vigência
  passam a valer na data de início. Cadastros existentes são preservados.
- Falhas revertem a troca inteira. Repetir o envio devolve a operação registrada.

## Segurança e autorização

A troca exige conta Master ativa e `subscriptions.manage`. O tenant vem da assinatura de origem.
A transação bloqueia a origem e as chaves compostas vinculam apenas assinaturas da mesma empresa.

## Arquivos relevantes

- `app/Actions/Subscriptions/ChangeSubscriptionPlan.php`
- `app/Models/SubscriptionPlanChange.php`
- `app/Filament/Resources/Subscriptions/SubscriptionResource.php`
- `database/migrations/2026_12_01_200037_create_subscription_plan_changes_table.php`
- `tests/Feature/Filament/SubscriptionPlanChangeTest.php`

## Critérios de aceitação

- Registrar trocas imediatas e programadas e consultar a origem da troca.
- Impedir vigências sobrepostas, duplicação, alteração indevida de empresa e alteração da origem em caso de falha.

## Testes obrigatórios

Validar modalidades, preços históricos, troca revogada, conflito de datas, permissões, isolamento e regras de acesso no PostgreSQL.

## Decisões técnicas

A troca reutiliza a criação e o encerramento existentes. A constraint de exclusão de vigências permanece
responsável por impedir sobreposições no banco.

## Resultado

A ação **Trocar plano** está disponível nas assinaturas vigentes em **Master → Comercialização →
Assinaturas SaaS**. A migration de histórico foi aplicada no PostgreSQL local.

- Os testes focados passaram com 16 testes e 145 asserções no PostgreSQL.
- `php artisan test -d memory_limit=256M` passou com 310 testes e 2077 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
