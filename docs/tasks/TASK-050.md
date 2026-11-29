# TASK-050 — Relatórios financeiros

## Status

COMPLETED

## Objetivo

Consultar receitas, despesas, saldo realizado e contas em aberto no painel.

## Dependências

Lançamentos, categorias, contas a pagar e receber, permissões de financeiro e relatórios.

## Escopo

Resumo por moeda, detalhamento realizado por categoria, situação atual das contas e filtros por período e unidade.

## Fora do escopo

Exportação, conversão entre moedas, DRE, projeções e reconstrução histórica do estado das contas.

## Regras de negócio

- O realizado usa a data da movimentação, inclui recebimentos e pagamentos integrados e exclui lançamentos cancelados.
- O período inclui as datas inicial e final. As contas em aberto são selecionadas pelo vencimento. O atraso é avaliado na data corrente da barbearia.
- Contas baixadas ou canceladas não entram nos valores pendentes. Uma baixa já contabilizada entra apenas no realizado.
- Valores são agrupados por moeda. O saldo realizado é receitas menos despesas.

## Segurança e autorização

A consulta exige `financial.view` e `reports.view` em contexto ativo de empresa, inclusive nas atualizações Livewire.

## Arquivos relevantes

- `app/Services/Reports/FinancialReport.php`
- `app/Filament/Company/Pages/FinancialReports.php`
- `resources/views/filament/company/pages/financial-reports.blade.php`
- `tests/Feature/Filament/FinancialReportPanelTest.php`

## Critérios de aceitação

- Exibir totais exatos por período, unidade e moeda.
- Diferenciar valores realizados, pendentes e vencidos.
- Paginar o detalhamento e impedir acesso cruzado.

## Testes obrigatórios

Validar agregações, cancelamentos, baixas, precisão, limites de período, permissões e isolamento no PostgreSQL.

## Decisões técnicas

Agregações são feitas no PostgreSQL com valores decimais. A tela formata os totais como texto para preservar centavos em valores grandes.

## Resultado

Página disponível no menu **Financeiro → Relatórios financeiros**. O filtro abre no mês
corrente da barbearia e inclui unidades arquivadas com histórico. A seleção de unidade é
validada no tenant atual. A implementação usa as tabelas existentes, sem migration.

- `php artisan test --filter=FinancialReportPanelTest` passou com 4 testes e 37 asserções no PostgreSQL.
- `php artisan test` passou com 253 testes e 1463 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
