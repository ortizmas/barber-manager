# TASK-056 — Programa de fidelidade

## Status

COMPLETED

## Objetivo

Configurar um programa de pontos por barbearia e registrar acúmulo e resgate por cliente.

## Dependências

Cadastro de clientes, pagamentos de atendimento, vendas de produtos, painel da barbearia e permissão `loyalty.manage`.

## Escopo

Configuração do programa, crédito automático em operações elegíveis, saldo por cliente,
resgate confirmado e extrato com a origem dos créditos e identificação da recompensa.

## Fora do escopo

Cupons (TASK-057), assinaturas (TASK-058), expiração de pontos, resgate pelo portal público
e aplicação de desconto ao caixa.

## Regras de negócio

- O programa inicia desativado. Após habilitação, cada atendimento pago ou venda com cliente ativo
  identificado credita a quantidade configurada, uma vez por lançamento financeiro.
- Compras, vendas sem cliente e operações anteriores à habilitação não geram créditos retroativos.
- O saldo é compartilhado pelas unidades da empresa. Alterar ou desativar o programa preserva o saldo.
- Resgatar debita os pontos configurados e grava a recompensa no histórico. A ação registra a entrega
  da recompensa pela equipe. O atendimento ou venda conserva seu valor financeiro.
- Resgates exigem cliente e programa ativos e saldo suficiente. Repetir o mesmo envio preserva o resgate original.

## Segurança e autorização

Configuração, consulta e resgate exigem `loyalty.manage`. O acúmulo automático integra as transações
de pagamento e venda existentes. O tenant e o operador vêm do backend. FKs compostas protegem
as referências. Resgates concorrentes do mesmo cliente são serializados no PostgreSQL.

## Arquivos relevantes

- `app/Actions/Loyalty/`
- `app/Models/LoyaltyProgram.php` e `app/Models/LoyaltyMovement.php`
- `app/Policies/LoyaltyProgramPolicy.php`
- `app/Filament/Company/Pages/LoyaltySettings.php` e `app/Filament/Company/Pages/LoyaltyLedger.php`
- `database/migrations/2026_11_29_200030_create_loyalty_tables.php`
- `tests/Feature/Filament/LoyaltyProgramPanelTest.php`

## Critérios de aceitação

- Configurar a regra, consultar os pontos e registrar resgates pelo painel.
- Creditar pontos automaticamente em pagamentos elegíveis, com idempotência e integridade transacional.
- Bloquear resgates sem saldo e impedir acesso cruzado.

## Testes obrigatórios

Validar configuração, pagamentos, vendas, idempotência, resgate, permissões e isolamento em PostgreSQL.

## Decisões técnicas

Créditos e débitos são linhas do mesmo extrato. O saldo é calculado pela soma das linhas.
O crédito é vinculado ao pagamento e o débito preserva o nome e o custo da recompensa aplicada.

## Resultado

A configuração e os resgates estão em **Fidelidade → Programa de fidelidade**. O histórico
está em **Fidelidade → Extrato de pontos**. A migration foi aplicada no PostgreSQL local.

- Os testes focados de fidelidade, pagamentos e compras e vendas passaram com 14 testes e 137 asserções.
- `php artisan test -d memory_limit=256M` passou com 278 testes e 1762 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
