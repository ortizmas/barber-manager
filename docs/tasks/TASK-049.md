# TASK-049 — Pagamento de comissões

## Status

COMPLETED

## Objetivo

Quitar comissões individuais no painel e registrar a despesa correspondente.

## Dependências

Comissões, categorias de despesa, métodos de pagamento, lançamentos e caixa.

## Escopo

Consultar comissões pendentes e pagas e registrar a quitação integral.

## Fora do escopo

Pagamentos em lote, pagamentos parciais, estorno e execução de transferências externas.

## Regras de negócio

- O pagamento preserva valor e moeda da comissão, utiliza a unidade da receita de origem e ocorre na data local corrente.
- O operador seleciona categoria de despesa e método de pagamento ativos.
- Dinheiro exige caixa aberto na unidade e na moeda da comissão.
- Cada comissão aceita uma única despesa de quitação. Lançamentos vinculados não aceitam cancelamento avulso.
- A despesa guarda o operador, o instante e o método de pagamento.

## Segurança e autorização

O pagamento requer as permissões de leitura e gestão de comissões e `financial.manage`. O contexto determina a empresa, e o banco protege unicidade e referências entre empresas.

## Arquivos relevantes

- `app/Actions/FinancialEntries/RecordFinancialEntry.php`
- `app/Models/Commission.php` e `app/Policies/CommissionPolicy.php`
- `app/Filament/Company/Resources/Commissions/CommissionResource.php`
- `database/migrations/2026_11_29_200025_link_commission_payments_to_entries.php`
- `tests/Feature/Filament/CommissionPaymentTest.php`

## Critérios de aceitação

- Operador autorizado pode quitar e consultar a situação no painel.
- Despesa conserva o valor e a moeda, e integra o caixa para dinheiro.
- IDs externos, métodos inativos e tentativas duplicadas não alteram o financeiro.

## Testes obrigatórios

Validar o fluxo Livewire, integração com caixa, autorização, isolamento e integridade no PostgreSQL.

## Decisões técnicas

A despesa é a própria quitação. O bloqueio da comissão e a referência única protegem operações concorrentes.

## Resultado

- Testes focados de comissões, pagamentos e caixa passaram com 18 testes e 113 asserções no PostgreSQL.
- Laravel Pint e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 249 testes e 1426 asserções no PostgreSQL.
