# TASK-054 — Controle de saldo

## Status

COMPLETED

## Objetivo

Consultar o saldo atual por produto e unidade e impedir saídas acima do disponível.

## Dependências

Catálogo de produtos, unidades e histórico de movimentações da TASK-053.

## Escopo

Consulta de saldo em unidade selecionada, busca por produto ou SKU e validação transacional
de toda saída registrada pela Action de movimentações.

## Fora do escopo

Reservas, inventário físico, transferências, saldo em data passada e compras e vendas.

## Regras de negócio

- O saldo atual é a soma de entradas menos saídas registradas por empresa, unidade e produto.
- O painel mostra zero para produtos sem movimentações e preserva eventuais saldos negativos históricos.
- Uma saída exige saldo suficiente. Entradas podem recompor um saldo negativo preexistente.
- A data operacional permanece no histórico. O limite da saída usa o saldo atual.
- Repetir uma solicitação já gravada devolve a mesma movimentação.

## Segurança e autorização

A consulta exige `stock.view`. O registro exige `stock.manage`. A unidade e os totais
são consultados no tenant atual, inclusive nas atualizações Livewire.

## Arquivos relevantes

- `app/Services/Inventory/StockBalance.php`
- `app/Actions/StockMovements/RecordStockMovement.php`
- `app/Filament/Company/Pages/StockBalances.php`
- `resources/views/filament/company/pages/stock-balances.blade.php`
- `tests/Feature/Filament/StockBalancePanelTest.php`
- `tests/Feature/Inventory/StockBalanceConcurrencyTest.php`

## Critérios de aceitação

- Consultar o saldo de um produto em cada unidade, inclusive estoque zero.
- Bloquear uma saída maior que o saldo e aceitar uma saída que o zere.
- Serializar saídas concorrentes do mesmo par produto/unidade e preservar a idempotência.

## Testes obrigatórios

Validar consulta, permissões e isolamento com dois tenants, movimentos preexistentes,
envios repetidos e duas saídas concorrentes no PostgreSQL.

## Decisões técnicas

O histórico continua sendo a fonte do saldo. O cálculo usa a agregação do PostgreSQL e o registro
obtém um bloqueio transacional por empresa, unidade e produto antes de consultar o saldo.
Os índices existentes atendem à consulta. A tarefa não requer migration.

## Resultado

Consulta disponível em **Estoque → Saldo de estoque**. Saídas acima do saldo atual
são rejeitadas na operação de registro.

- Os testes de saldo, movimentações e concorrência passaram com 8 testes e 97 asserções no PostgreSQL.
- `php artisan test` passou com 269 testes e 1653 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
