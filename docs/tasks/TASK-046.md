# TASK-046 — Abertura e fechamento de caixa

## Status

COMPLETED

## Objetivo

Abrir, conferir e fechar o caixa físico de cada unidade.

## Dependências

Unidades, métodos de pagamento, lançamentos e permissões de caixa.

## Escopo

Uma sessão aberta por unidade, saldo inicial, vínculo com lançamentos em dinheiro, valor contado no fechamento e histórico de diferenças.

## Fora do escopo

Sangria, suprimento, pagamentos de atendimentos, reabertura e conciliação de cartões.

## Regras de negócio

- A abertura recebe saldo inicial não negativo e fixa a moeda da empresa.
- Lançamentos em dinheiro da data local corrente, na mesma unidade e moeda, são vinculados ao caixa aberto no momento da gravação. Outros lançamentos mantêm o fluxo financeiro existente.
- O saldo esperado é o inicial mais receitas menos despesas vinculadas e válidas. O fechamento registra valor contado, saldo esperado e diferença.
- Lançamentos vinculados podem ser cancelados enquanto o caixa estiver aberto. Após o fechamento, o cancelamento avulso fica bloqueado para preservar a conferência.
- A abertura e o fechamento registram operador e instante UTC.

## Segurança e autorização

Leitura com `cashier.view` e operação com `cashier.manage`. Contexto de tenant e chaves compostas protegem os vínculos. O bloqueio de unidade serializa abertura e fechamento com movimentações, e um índice parcial impede sessões abertas duplicadas.

## Arquivos relevantes

- `app/Actions/CashSessions/`
- `app/Models/CashSession.php` e `app/Policies/CashSessionPolicy.php`
- `app/Filament/Company/Resources/CashSessions/`
- `database/migrations/2026_11_29_200022_create_cash_sessions_table.php`
- `tests/Feature/Filament/CashSessionPanelTest.php`

## Critérios de aceitação

- Operadores podem abrir, consultar e fechar caixas de sua empresa.
- O fechamento calcula valores decimais e preserva os dados originais.
- Operações fora da empresa, concorrentes e repetidas respeitam as restrições.

## Testes obrigatórios

Validar o painel, autorizações, isolamento, vínculos de dinheiro, saldo e preservação do fechamento no PostgreSQL.

## Decisões técnicas

A sessão é vinculada na gravação e não é inferida pela data dos lançamentos após o fechamento.

## Resultado

- Testes focados de caixa, lançamentos e contas passaram com 14 testes e 110 asserções no PostgreSQL.
- Laravel Pint e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 235 testes e 1345 asserções no PostgreSQL.
