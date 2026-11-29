# TASK-045 — Contas a pagar e receber

## Status

COMPLETED

## Objetivo

Acompanhar valores a pagar e a receber por unidade e registrar sua baixa no financeiro.

## Dependências

Categorias, métodos de pagamento, receitas e despesas e contexto de tenant.

## Escopo

Cadastrar, listar, buscar, filtrar, baixar integralmente e cancelar contas abertas.

## Fora do escopo

Parcelamento, baixas parciais, reversão de baixa, conciliação, cobrança e pagamentos externos.

## Regras de negócio

- A conta exige unidade, categoria compatível, descrição, valor positivo e vencimento. A moeda é fixada no cadastro.
- A conta aberta fica vencida quando a data local ultrapassa seu vencimento.
- Baixar uma conta cria um único lançamento realizado, com a moeda e o valor da conta. O método e a data da movimentação são informados na baixa.
- Cancelar uma conta aberta exige motivo e preserva o registro. O lançamento vinculado a uma baixa não aceita cancelamento avulso.
- A gravação da baixa e o vínculo com o lançamento são atômicos.

## Segurança e autorização

Leitura via `financial.view` e gestão via `financial.manage`. O contexto resolve a empresa. Chaves compostas protegem as referências e o bloqueio de linha serializa baixa e cancelamento.

## Arquivos relevantes

- `app/Actions/FinancialObligations/`
- `app/Models/FinancialObligation.php`
- `app/Filament/Company/Resources/FinancialObligations/`
- `database/migrations/2026_11_29_200021_create_financial_obligations_table.php`
- `tests/Feature/Filament/FinancialObligationTest.php`

## Critérios de aceitação

- Registrar, listar e filtrar contas da própria empresa.
- Baixar ou cancelar uma única vez, com trilha do operador.
- Rejeitar dados inconsistentes e associações entre empresas.
- Preservar o valor e a moeda da conta na baixa.

## Testes obrigatórios

Validar painel, isolamento, permissões, vencimento e integridade atômica no PostgreSQL.

## Decisões técnicas

A situação é derivada do vencimento e das referências persistidas. A baixa reutiliza a Action de lançamentos e vincula o registro à conta.

## Resultado

- Testes focados de contas, lançamentos e categorias passaram com 16 testes e 140 asserções no PostgreSQL.
- Laravel Pint e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 231 testes e 1313 asserções no PostgreSQL.
