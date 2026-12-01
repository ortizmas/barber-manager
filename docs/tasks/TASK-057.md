# TASK-057 — Cupons

## Status

COMPLETED

## Objetivo

Cadastrar cupons por empresa e aplicar descontos em recebimentos de atendimentos e em vendas de produtos.

## Dependências

Permissão de fidelidade, pagamentos de atendimentos, compras e vendas e caixa.

## Escopo

Cupons de valor fixo ou percentual, validade e limite de usos opcionais, inativação e
histórico do código, valor original, desconto e valor pago.

## Fora do escopo

Cupons no portal público, combinação de cupons, descontos de 100%, cupons por cliente e
emissão de cupom no resgate do programa de pontos.

## Regras de negócio

- A pesquisa de código ignora maiúsculas e minúsculas. O código é único na empresa.
- As datas de início e fim são inclusivas e seguem o fuso da barbearia.
- O cupom de valor fixo usa a moeda registrada. O percentual é arredondado para centavos.
- A operação deve manter pelo menos um centavo a pagar. O caixa e a comissão usam o valor líquido.
- O histórico de desconto é gravado na mesma transação do pagamento. Uma falha não consome o cupom.
- A repetição de uma venda mantém o desconto originalmente registrado.

## Segurança e autorização

Cadastro, consulta e edição exigem `loyalty.manage`. Aplicar um código usa a autorização do fluxo de
pagamento existente. A busca do cupom está isolada por empresa. As chaves estrangeiras compostas
protegem a referência ao cupom e ao lançamento.

## Arquivos relevantes

- `app/Actions/Coupons/`
- `app/Models/Coupon.php` e `app/Models/CouponRedemption.php`
- `app/Filament/Company/Resources/Coupons/`
- `database/migrations/2026_12_01_200031_create_coupons_tables.php`
- `tests/Feature/Filament/CouponPanelTest.php`, `AppointmentPaymentTest.php` e `InventoryOrderPanelTest.php`

## Critérios de aceitação

- Gerenciar cupons e registrar descontos nos dois fluxos do painel.
- Bloquear cupons indisponíveis, preços líquidos inválidos e acesso cruzado.
- Preservar valores financeiros, histórico e o limite de uso com integridade transacional.

## Testes obrigatórios

Validar cadastro, aplicação, arredondamento, validade, consumo, isolamento e rollback no PostgreSQL.

## Decisões técnicas

O uso de um cupom obtém um bloqueio de linha antes de consultar a disponibilidade. Cada
lançamento pode ter um resgate, com valores históricos preservados após alterações do cupom.

## Resultado

Cadastro em **Fidelidade → Cupons**. A migration foi aplicada no PostgreSQL local.

- Os testes focados de cupons, pagamentos e compras e vendas passaram com 16 testes e 147 asserções.
- `php artisan test -d memory_limit=256M` passou com 284 testes e 1812 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
