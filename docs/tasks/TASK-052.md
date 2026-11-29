# TASK-052 — Cadastro de fornecedores

## Status

COMPLETED

## Objetivo

Cadastrar e consultar fornecedores no painel da barbearia.

## Dependências

Painel Filament, contexto de tenant e permissão de fornecedores.

## Escopo

Cadastro, edição, inativação, reativação, busca e filtro por situação. Nome obrigatório.
CNPJ, e-mail e telefone opcionais.

## Fora do escopo

Compras, movimentações de estoque, integração fiscal e vínculo com produtos.

## Regras de negócio

- O cadastro pertence à empresa e pode ser usado por suas unidades.
- O CNPJ informado aceita os formatos numérico e alfanumérico. É validado pelos dígitos
  verificadores, armazenado sem pontuação e único na empresa, inclusive entre inativos.
- Desativar preserva o registro do fornecedor.

## Segurança e autorização

Consulta e edição exigem `suppliers.manage` em contexto válido. A Action autoriza o registro
e o tenant vem do contexto do backend.

## Arquivos relevantes

- `app/Models/Supplier.php`
- `app/Actions/Suppliers/SaveSupplier.php`
- `app/Policies/SupplierPolicy.php`
- `app/Filament/Company/Resources/Suppliers/`
- `database/migrations/2026_11_29_200027_create_suppliers_table.php`
- `tests/Feature/Filament/SupplierPanelTest.php`

## Critérios de aceitação

- Gerenciar fornecedores em português pelo painel.
- Validar os dados no backend e impedir CNPJ duplicado na empresa.
- Impedir consulta e edição entre empresas, inclusive em atualizações Livewire.

## Testes obrigatórios

Validar cadastro, consulta, edição, inativação, CNPJ numérico e alfanumérico, unicidade,
isolamento com dois tenants e verificação de permissões.

## Decisões técnicas

O cálculo do CNPJ reutiliza os pesos e o módulo 11 do validador existente, com suporte
alfanumérico ativado para fornecedores. A fórmula segue o
[manual da Receita Federal](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/documentos-tecnicos/cnpj/manual-dv-cnpj.pdf).

## Resultado

Cadastro disponível em **Estoque → Fornecedores**. A migration foi aplicada no PostgreSQL local
de desenvolvimento.

- `php artisan test --filter='SupplierPanelTest|CnpjTest|CustomerPanelTest'` passou com 15 testes e 93 asserções.
- `php artisan test` passou com 261 testes e 1556 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
