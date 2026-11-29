# TASK-028 — Cadastro de categorias de serviços

## Status

COMPLETED

## Objetivo

Cadastrar e organizar categorias de serviços no painel da barbearia.

## Dependências

Painel da barbearia, contexto de tenant, PostgreSQL e permissões `services.view` e `services.manage`.

## Escopo

Listagem paginada, busca por nome, filtro por situação, cadastro, edição, inativação e reativação.

## Fora do escopo

Cadastro e associação de serviços, ordenação manual e exclusão de categorias.

## Regras de negócio

- O nome é obrigatório, tem até 255 caracteres e deve ser único por empresa, inclusive entre categorias inativas. A comparação diferencia maiúsculas de minúsculas após remover espaços das extremidades.
- A descrição é opcional e tem até 500 caracteres.
- Categorias nascem ativas por padrão. A edição permite inativar e reativar.

## Segurança e autorização

A policy exige vínculo ativo e a permissão correspondente. A empresa é definida pelo contexto do servidor e o escopo global restringe listagens e resolução de IDs.

## Arquivos relevantes

- `app/Actions/ServiceCategories/SaveServiceCategory.php`
- `app/Models/ServiceCategory.php`
- `app/Policies/ServiceCategoryPolicy.php`
- `app/Filament/Company/Resources/ServiceCategories/`
- `database/migrations/2026_11_29_200007_create_service_categories_table.php`
- `tests/Feature/Filament/ServiceCategoryPanelTest.php`

## Critérios de aceitação

- Usuários autorizados podem listar, buscar e filtrar categorias da própria empresa.
- Usuários com permissão de gestão podem cadastrar, editar, inativar e reativar.
- Duplicatas na mesma empresa recebem erro no campo nome. Empresas diferentes podem usar o mesmo nome.
- Dados inválidos, IDs de outra empresa e gravações sem contexto são rejeitados no backend.

## Testes obrigatórios

Testar o painel e as atualizações Livewire com duas empresas, permissões de leitura e gestão, revogação, manipulação de identificadores, validação e unicidade.

## Decisões técnicas

A constraint composta garante unicidade mesmo em gravações concorrentes. A Action converte a violação em erro de validação do formulário.

## Resultado

- `php artisan test --filter=ServiceCategoryPanelTest` passou com 6 testes e 60 asserções no PostgreSQL.
- `php artisan test` passou com 126 testes e 470 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi executada no banco de testes.
