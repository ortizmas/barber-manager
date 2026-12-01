# TASK-059 — Cadastro de planos SaaS

## Status

COMPLETED

## Objetivo

Gerenciar o catálogo comercial de planos no painel Master.

## Dependências

Painel Master e permissão `plans.manage`.

## Escopo

Cadastro, busca, edição e ativação ou inativação de planos da plataforma.

## Fora do escopo

Assinaturas de empresas, funcionalidades e limites, período de teste e cobrança.

## Regras de negócio

- Cada plano possui código global único, nome, descrição opcional e periodicidade mensal ou anual.
- O código é normalizado para minúsculas e definido no cadastro.
- Preços são em BRL, com duas casas decimais e aceitam valor zero.
- O catálogo preserva planos inativos e seus códigos.

## Segurança e autorização

Acesso exclusivo a contas Master ativas com `plans.manage`. A Action e o painel aplicam a Policy.

## Arquivos relevantes

- `app/Actions/Plans/SavePlan.php`
- `app/Filament/Resources/Plans/`
- `app/Models/Plan.php` e `app/Policies/PlanPolicy.php`
- `database/migrations/2026_12_01_200033_create_plans_table.php`
- `tests/Feature/Filament/PlanPanelTest.php`

## Critérios de aceitação

- Criar, editar, filtrar e inativar pelo painel Master.
- Impedir duplicação de código e acesso de contas de empresa ou sem permissão.

## Testes obrigatórios

Validar o fluxo Filament, precisão monetária, unicidade global, permissões e tentativas de acesso
de duas empresas no PostgreSQL.

## Decisões técnicas

O catálogo é global. A periodicidade define a unidade comercial do preço, que é persistido em
`DECIMAL(12,2)`. O código imutável preserva uma referência estável para etapas posteriores.

## Resultado

Catálogo disponível em **Plataforma → Planos SaaS**, no painel Master.
A migration foi aplicada no PostgreSQL local.

- Os testes focados do catálogo e do painel Master passaram com 5 testes e 44 asserções.
- `php artisan test -d memory_limit=256M` passou com 291 testes e 1902 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
