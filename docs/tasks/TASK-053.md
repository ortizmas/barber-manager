# TASK-053 — Movimentações de estoque

## Status

COMPLETED

## Objetivo

Registrar e consultar entradas e saídas de produtos por unidade.

## Dependências

Unidades, catálogo de produtos, fornecedores e permissões de estoque.

## Escopo

Registro manual de entradas e saídas, histórico com busca e filtros, rastreabilidade de data,
motivo e operador e associação opcional de fornecedor na entrada.

## Fora do escopo

Cálculo de saldo e bloqueio por quantidade disponível (TASK-054), compras e vendas (TASK-055),
transferências e integração financeira.

## Regras de negócio

- Movimentações exigem produto e unidade ativos, quantidade inteira positiva, motivo e data até o dia atual da empresa.
- Entradas admitem fornecedor ativo. Cada envio é identificado por UUID e pode ser repetido com os mesmos dados sem duplicar.
- O painel preserva o histórico sem ações de exclusão ou edição.

## Segurança e autorização

A consulta exige `stock.view`; o registro exige `stock.manage`. A empresa e o operador vêm do
contexto e da sessão. Chaves estrangeiras compostas protegem as referências da empresa.

## Arquivos relevantes

- `app/Actions/StockMovements/RecordStockMovement.php`
- `app/Models/StockMovement.php`
- `app/Policies/StockMovementPolicy.php`
- `app/Filament/Company/Resources/StockMovements/`
- `database/migrations/2026_11_29_200028_create_stock_movements_table.php`
- `tests/Feature/Filament/StockMovementPanelTest.php`

## Critérios de aceitação

- Criar entradas e saídas e consultar o histórico em português.
- Validar datas, quantidades, referências e permissão no backend.
- Impedir duplicação de envios e acesso cruzado.

## Testes obrigatórios

Validar fluxo no painel, regras de negócio, escopo de dois tenants, PostgreSQL e idempotência.

## Decisões técnicas

A tabela guarda a direção da movimentação e a quantidade positiva. A data operacional tem
granularidade de dia, com limite calculado no fuso da empresa. O instante de criação segue UTC.

## Resultado

Histórico e registro disponíveis em **Estoque → Movimentações de estoque**. A migration foi
aplicada no PostgreSQL local de desenvolvimento.

- `php artisan test --filter=StockMovementPanelTest` passou com 4 testes e 59 asserções no PostgreSQL.
- `php artisan test` passou com 265 testes e 1615 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
