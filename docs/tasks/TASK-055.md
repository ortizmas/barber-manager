# TASK-055 — Compras e vendas

## Status

COMPLETED

## Objetivo

Registrar compras e vendas de produtos à vista por unidade com histórico e integração ao estoque e financeiro.

## Dependências

Catálogo de produtos, fornecedores, clientes, movimentações, saldo, lançamentos financeiros e caixa.

## Escopo

Operações no painel com até 25 produtos distintos, histórico, detalhamento, lançamento financeiro único
e movimentação de estoque por item. Pagamento em dinheiro integrado ao caixa.

## Fora do escopo

Compras e vendas a prazo, parcelamento, descontos, emissão fiscal, devoluções, cancelamento integrado e fidelização.

## Regras de negócio

- Compras exigem fornecedor ativo, custo unitário informado e categoria de despesa.
- Vendas usam o preço atual de cada produto ativo, categoria de receita e admitem cliente ativo opcional.
- A operação é registrada na data corrente da empresa, na moeda configurada, e exige total positivo.
- Dinheiro exige caixa aberto na unidade e moeda da operação.
- Qualquer falha reverte toda a operação, inclusive itens anteriores, estoque e financeiro.
- A repetição de uma solicitação bem-sucedida devolve o registro original. Cada item mantém o preço registrado.
- O painel de receitas e despesas preserva lançamentos da operação e impede cancelamento isolado.

## Segurança e autorização

Consulta exige as permissões de leitura de estoque e financeiro. A criação exige também suas permissões
de gestão. A empresa e o operador vêm do contexto autenticado. As referências são validadas no tenant no
backend e protegidas por chaves estrangeiras compostas.

## Arquivos relevantes

- `app/Actions/InventoryOrders/RecordInventoryOrder.php`
- `app/Models/InventoryOrder.php` e `app/Models/InventoryOrderItem.php`
- `app/Policies/InventoryOrderPolicy.php`
- `app/Filament/Company/Resources/InventoryOrders/`
- `database/migrations/2026_11_29_200029_create_inventory_orders_tables.php`
- `tests/Feature/Filament/InventoryOrderPanelTest.php`

## Critérios de aceitação

- Registrar e consultar compras e vendas com vários produtos pelo painel.
- Preservar preços, saldo de estoque, valores financeiros e histórico em uma única transação.
- Bloquear vendas sem saldo, operações em dinheiro sem caixa, duplicação e vínculos entre empresas.

## Testes obrigatórios

Validar entrada e saída, cálculo exato, permissões, isolamento, idempotência, rollback e conciliação de caixa em PostgreSQL.

## Decisões técnicas

A operação reutiliza as Actions de estoque e financeiro. Os bloqueios dos itens são adquiridos por
ordem de produto antes de registrar movimentações. O total é calculado com aritmética decimal.

## Resultado

Cadastro e histórico disponíveis em **Estoque → Compras e vendas**. A migration foi
aplicada no PostgreSQL local de desenvolvimento.

- `php artisan test --filter=InventoryOrderPanelTest` passou com 5 testes e 69 asserções no PostgreSQL.
- A primeira execução da suíte completa atingiu o limite local de 128 MB de memória do PHP.
  `php artisan test -d memory_limit=256M` passou com 274 testes e 1722 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
