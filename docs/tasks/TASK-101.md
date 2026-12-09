# TASK-101 — Testes diretos das Actions financeiras e de estoque

## Status

PENDING

## Objetivo

Cobrir as regras de dinheiro e estoque sem depender das telas Filament.

## Dependências

FASE 06 e FASE 07.

## Escopo

- Testes de `RecordFinancialEntry`, `RecordInventoryOrder`, abertura e fechamento de caixa, cálculo e pagamento de comissões.
- Casos de valores, estornos, duplicidade e registros de outra empresa.

## Fora do escopo

Reescrever os testes de tela existentes.

## Regras de negócio

Seguir o padrão de testes existente, no PostgreSQL.

## Segurança e autorização

Cobrir tentativa de usar IDs de outra empresa em cada Action.

## Arquivos relevantes

- `app/Actions/FinancialEntries/RecordFinancialEntry.php`
- `app/Actions/InventoryOrders/RecordInventoryOrder.php`
- `app/Actions/CashSessions/`
- `app/Actions/Commissions/`
- `tests/Feature/Actions/`

## Critérios de aceitação

- Cada Action do escopo tem testes de caminho feliz, validação, duplicidade e isolamento.

## Testes obrigatórios

Os próprios testes desta tarefa.

## Origem

Revisão de escopo de 2026-12-08.
