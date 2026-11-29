# TASK-044 — Receitas e despesas

## Status

COMPLETED

## Objetivo

Registrar e consultar receitas e despesas já realizadas no painel da barbearia.

## Dependências

Unidades, categorias financeiras, métodos de pagamento e contexto de tenant.

## Escopo

Cadastro, busca, filtros, consulta e cancelamento de lançamentos realizados.

## Fora do escopo

Contas a pagar e receber, conciliação, caixa, pagamentos de atendimentos e relatórios consolidados.

## Regras de negócio

- O lançamento exige unidade, categoria do mesmo tipo, método de pagamento, descrição, valor positivo e data da movimentação.
- O valor é decimal na moeda da empresa no momento do registro. A data contábil usa o calendário local e pode ser até o dia atual.
- Unidade, categoria e método devem estar ativos ao lançar. As referências históricas são preservadas.
- Lançamentos gravados são imutáveis pelo painel. O cancelamento exige motivo e preserva valor, referências, autor, horário e operador do cancelamento.
- Uma reexecução com a mesma chave de requisição não cria outro lançamento.

## Segurança e autorização

Leitura via `financial.view` e gestão via `financial.manage`. Chaves compostas impedem vínculos entre empresas ou categorias de tipo incompatível. Operações usam o contexto da empresa e o usuário autenticado.

## Arquivos relevantes

- `app/Actions/FinancialEntries/`
- `app/Models/FinancialEntry.php`
- `app/Policies/FinancialEntryPolicy.php`
- `app/Filament/Company/Resources/FinancialEntries/`
- `database/migrations/2026_11_29_200020_create_financial_entries_table.php`
- `tests/Feature/Filament/FinancialEntryPanelTest.php`

## Critérios de aceitação

- Usuários autorizados podem registrar, consultar, filtrar e cancelar lançamentos da empresa.
- Valores inválidos e vínculos incompatíveis são rejeitados.
- Repetições não duplicam lançamentos, e o cancelamento conserva a trilha de auditoria.

## Testes obrigatórios

Validar fluxo Livewire, dois tenants, enums, valores decimais, idempotência, cancelamento e integridade no PostgreSQL.

## Decisões técnicas

O modelo usa a enumeração de receitas e despesas já existente nas categorias. O banco impede que uma categoria usada seja convertida para outro tipo.

## Resultado

- `php artisan test --filter='FinancialEntryPanelTest|FinancialCategoryPanelTest|PaymentMethodPanelTest'` passou com 18 testes e 165 asserções no PostgreSQL.
- Laravel Pint e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 226 testes e 1275 asserções no PostgreSQL.
