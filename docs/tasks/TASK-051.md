# TASK-051 — Cadastro de produtos

## Status

COMPLETED

## Objetivo

Cadastrar e consultar produtos no painel da barbearia.

## Dependências

Contexto de tenant, painel Filament, permissões de produtos e moeda da empresa.

## Escopo

Listagem com busca por nome e SKU, filtro de situação, cadastro, edição e inativação.

## Fora do escopo

Fornecedores, movimentações, saldo de estoque, compras, vendas e integração com caixa.

## Regras de negócio

- O SKU é obrigatório, normalizado para maiúsculas e único por empresa, inclusive para produtos inativos.
- O preço de venda é não negativo, com até duas casas decimais, e segue a moeda da empresa.
- Produtos podem ser reativados pela edição. O painel preserva os registros.

## Segurança e autorização

`products.view` autoriza consulta e `products.manage` autoriza alteração. O contexto de tenant
determina a empresa e o escopo das consultas no painel. A Action valida as permissões e o vínculo do produto.

## Arquivos relevantes

- `app/Models/Product.php`
- `app/Actions/Products/SaveProduct.php`
- `app/Policies/ProductPolicy.php`
- `app/Filament/Company/Resources/Products/`
- `database/migrations/2026_11_29_200026_create_products_table.php`
- `tests/Feature/Filament/ProductPanelTest.php`

## Critérios de aceitação

- Cadastrar, consultar, editar e inativar produtos em português.
- Validar SKU e preço no backend e preservar a unicidade no PostgreSQL.
- Isolar listagem, acesso direto e atualizações por empresa.

## Testes obrigatórios

Testar cadastro e edição pelo painel, validação de valores, unicidade do SKU
e isolamento de dois tenants com perfis de acesso diferentes.

## Decisões técnicas

O catálogo é compartilhado pelas unidades da empresa. O preço usa `DECIMAL(12,2)`.
A chave composta por empresa e identificador permite referências futuras com integridade por tenant.

## Resultado

O catálogo está disponível em **Estoque → Produtos**. A migration foi aplicada no
PostgreSQL local de desenvolvimento.

- `php artisan test --filter=ProductPanelTest` passou com 4 testes e 48 asserções no PostgreSQL.
- `php artisan test` passou com 257 testes e 1511 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
