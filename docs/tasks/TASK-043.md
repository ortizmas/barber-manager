# TASK-043 — Métodos de pagamento

## Status

COMPLETED

## Objetivo

Cadastrar os métodos de pagamento aceitos pela barbearia para uso no módulo financeiro.

## Dependências

Painel da barbearia, contexto de tenant, PostgreSQL e permissões `financial.view` e `financial.manage`.

## Escopo

Listar, buscar, filtrar, cadastrar, editar, inativar e reativar métodos de pagamento.

## Fora do escopo

Processamento de pagamentos, credenciais de integração, cobrança, taxas, parcelamento, cadastro automático de métodos e exclusão de registros.

## Regras de negócio

- O nome é obrigatório, tem até 255 caracteres e é único por empresa, inclusive entre métodos inativos. A comparação diferencia maiúsculas de minúsculas após remover espaços das extremidades.
- O tipo é obrigatório. Os tipos aceitos são dinheiro, Pix, cartão de crédito, cartão de débito, transferência bancária, boleto e outro.
- A descrição é opcional e tem até 500 caracteres. O método nasce ativo por padrão.
- A inativação preserva o cadastro para consulta histórica.

## Segurança e autorização

`financial.view` autoriza leitura e `financial.manage` autoriza gestão. A policy exige vínculo ativo com o tenant. O servidor determina a empresa pelo contexto. O PostgreSQL valida o tipo e garante unicidade por empresa.

## Arquivos relevantes

- `app/Enums/PaymentMethodType.php`
- `app/Models/PaymentMethod.php` e `app/Policies/PaymentMethodPolicy.php`
- `app/Actions/PaymentMethods/SavePaymentMethod.php`
- `app/Filament/Company/Resources/PaymentMethods/`
- `database/migrations/2026_11_29_200019_create_payment_methods_table.php`
- `tests/Feature/Filament/PaymentMethodPanelTest.php`

## Critérios de aceitação

- Usuários autorizados podem listar, buscar e filtrar métodos da própria empresa.
- Gestores podem cadastrar, alterar e alternar a situação de um método.
- Nomes duplicados e tipos inválidos são rejeitados. Empresas diferentes podem usar o mesmo nome.
- Requisições Livewire e acesso direto por URL respeitam as permissões e o isolamento.

## Testes obrigatórios

Validar cadastro e edição, alternância de situação, filtros, nomes duplicados, tipos inválidos, autorização, manipulação de IDs e isolamento com duas empresas no PostgreSQL.

## Decisões técnicas

Os métodos ficam no grupo Financeiro. A validação dos campos de cadastro é compartilhada com as categorias. O tipo classifica o método e o nome permite distinguir, por exemplo, duas maquininhas.

## Resultado

- `php artisan test --filter='PaymentMethodPanelTest|FinancialCategoryPanelTest|ServiceCategoryPanelTest'` passou com 19 testes e 185 asserções no PostgreSQL.
- Laravel Pint e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 221 testes e 1235 asserções no PostgreSQL.
