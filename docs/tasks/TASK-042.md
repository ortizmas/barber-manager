# TASK-042 — Categorias financeiras

## Status

COMPLETED

## Objetivo

Organizar as categorias de receitas e despesas de cada barbearia.

## Dependências

Painel da barbearia, contexto de tenant, PostgreSQL e permissões `financial.view` e `financial.manage`.

## Escopo

Listagem paginada, busca por nome, filtros por tipo e situação, cadastro, edição, inativação e reativação.

## Fora do escopo

Lançamentos, contas, formas de pagamento, categorias predefinidas e exclusão de registros.

## Regras de negócio

- Tipo obrigatório, com os valores receita ou despesa.
- Nome obrigatório de até 255 caracteres. O nome é único por empresa e tipo, inclusive para categorias inativas. A comparação diferencia maiúsculas de minúsculas após remover espaços nas extremidades.
- Descrição opcional de até 500 caracteres. A categoria começa ativa por padrão.
- A inativação preserva a categoria para uso histórico.

## Segurança e autorização

A leitura usa `financial.view`, e a gestão usa `financial.manage`. A policy exige vínculo ativo com o tenant do contexto. O backend ignora identificadores de empresa do formulário. O PostgreSQL garante tipo válido e unicidade por empresa e tipo.

## Arquivos relevantes

- `app/Enums/FinancialCategoryType.php`
- `app/Models/FinancialCategory.php` e `app/Policies/FinancialCategoryPolicy.php`
- `app/Actions/FinancialCategories/SaveFinancialCategory.php`
- `app/Filament/Company/Resources/FinancialCategories/`
- `database/migrations/2026_11_29_200018_create_financial_categories_table.php`
- `tests/Feature/Filament/FinancialCategoryPanelTest.php`

## Critérios de aceitação

- Usuários autorizados podem listar e filtrar as categorias da própria empresa.
- Gestores podem cadastrar, editar, inativar e reativar.
- Categorias com mesmo nome e tipo na mesma empresa são rejeitadas. O mesmo nome pode existir em tipos ou empresas diferentes.
- Requisições ao painel e Livewire respeitam a autorização e o escopo de tenant.

## Testes obrigatórios

Validar permissões, manipulação de identificadores, dois tenants, tipos inválidos, unicidade e alternância da situação no PostgreSQL.

## Decisões técnicas

As categorias são cadastradas no grupo Financeiro. A Action compartilha a validação dos campos comuns com categorias de serviços e mantém as regras específicas do financeiro.

## Resultado

- `php artisan test --filter='FinancialCategoryPanelTest|ServiceCategoryPanelTest'` passou com 12 testes e 122 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 214 testes e 1172 asserções no PostgreSQL.
