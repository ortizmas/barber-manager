# TASK-060 — Cadastro de assinaturas SaaS

## Status

COMPLETED

## Objetivo

Vincular empresas a planos comerciais e administrar a vigência no painel Master.

## Dependências

Cadastro de empresas, planos SaaS, painel Master e permissão `subscriptions.manage`.

## Escopo

Cadastro de assinatura atual ou futura, consulta do histórico e cancelamento com motivo e responsável.

## Fora do escopo

Cobrança, renovação automática, alteração de plano, período de teste, benefícios por plano e bloqueio do acesso da empresa.

## Regras de negócio

- Novas assinaturas exigem empresa e plano ativos.
- O início padrão é hoje no fuso da empresa. Inícios futuros podem ser programados.
- A expiração é exclusiva e calculada pelo intervalo mensal ou anual; datas sem dia correspondente usam o último dia do mês.
- Cancelamentos são imediatos e preservam autor, instante e motivo. A empresa pode iniciar outro contrato na data do cancelamento.
- A empresa não pode ter contratos com vigências sobrepostas. O cadastro preserva o nome, a periodicidade, o preço e a moeda do plano contratado.
- Repetições do mesmo envio preservam o registro original.

## Segurança e autorização

Acesso administrativo exige conta Master ativa e `subscriptions.manage`. Assinaturas têm escopo de
tenant por padrão. A consulta global é explicitamente autorizada no painel Master e no controle de idempotência.

## Arquivos relevantes

- `app/Actions/Subscriptions/`
- `app/Filament/Resources/Subscriptions/`
- `app/Models/Subscription.php` e `app/Policies/SubscriptionPolicy.php`
- `database/migrations/2026_12_01_200034_create_subscriptions_table.php`
- `tests/Feature/Filament/SubscriptionPanelTest.php`

## Critérios de aceitação

- Cadastrar e consultar assinaturas SaaS no painel Master.
- Preservar termos e cancelamentos históricos.
- Impedir sobreposições, duplicação e acessos indevidos.

## Testes obrigatórios

Validar vigências, cancelamentos, preços históricos, dois tenants, permissões e constraints PostgreSQL.

## Decisões técnicas

A vigência usa datas no fuso da empresa. O instante do cancelamento é gravado em UTC.
Uma constraint de exclusão no PostgreSQL garante a integridade entre transações concorrentes.

## Resultado

Disponível em **Plataforma → Assinaturas SaaS**, no painel Master.
A migration foi aplicada no PostgreSQL local.

- Os testes focados de assinaturas, planos e painel Master passaram com 9 testes e 92 asserções.
- `php artisan test -d memory_limit=256M` passou com 295 testes e 1950 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.

### Corrigir cancelamento

Em **Comercialização → Assinaturas SaaS**, use **Reativar** na assinatura cancelada e informe o motivo. A reativação usa as datas originais, exige empresa ativa e é recusada após o término original ou quando há sobreposição com outro contrato. A auditoria guarda o cancelamento anterior, o motivo da reativação e o administrador responsável.
