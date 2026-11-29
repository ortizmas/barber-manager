# TASK-029 — Cadastro de serviços

## Status

COMPLETED

## Objetivo

Gerenciar os serviços oferecidos pela barbearia no painel da empresa.

## Dependências

TASK-028, painel da barbearia, contexto de tenant e permissões `services.view` e `services.manage`.

## Escopo

Cadastro, edição, listagem paginada, busca por nome, filtros por categoria e situação, inativação e reativação.

## Fora do escopo

Vínculos com profissionais, agenda, comissões e exclusão de serviços.

## Regras de negócio

- Nome obrigatório de até 255 caracteres, único por empresa após remoção de espaços das extremidades e com distinção entre maiúsculas e minúsculas. Descrição opcional de até 500 caracteres.
- Categoria obrigatória da própria empresa. A situação da categoria e a do serviço são independentes.
- Preço decimal não negativo, com até duas casas decimais, na moeda da barbearia. Duração em minutos inteiros de 1 a 1.440.
- Serviço ativo por padrão. A edição permite inativar e reativar o registro.

## Segurança e autorização

Policy exige usuário ativo na empresa do contexto e permissão de leitura ou gestão. O formulário usa categorias escopadas. A Action valida o vínculo e uma chave estrangeira composta garante a integridade da categoria por empresa no PostgreSQL.

## Arquivos relevantes

- `app/Actions/Services/SaveService.php`
- `app/Models/Service.php`
- `app/Policies/ServicePolicy.php`
- `app/Filament/Company/Resources/Services/`
- `database/migrations/2026_11_29_200008_create_services_table.php`
- `tests/Feature/Filament/ServicePanelTest.php`

## Critérios de aceitação

- Usuário autorizado pode listar, buscar e filtrar serviços da própria empresa.
- Usuário com permissão de gestão pode cadastrar, editar, inativar e reativar.
- O backend rejeita dados inválidos, manipulação de IDs e categorias de outra empresa.
- O PostgreSQL preserva a precisão monetária e rejeita vínculos entre empresas.

## Testes obrigatórios

Validar fluxo Livewire com duas empresas, autorização, busca, alteração de situação, preço, duração, categoria inválida, unicidade e integridade da chave estrangeira.

## Decisões técnicas

Preço persistido como `numeric(12, 2)`. A Action normaliza a vírgula decimal antes da validação.

## Resultado

- `php artisan test --filter=ServicePanelTest` passou com 8 testes e 61 asserções no PostgreSQL.
- `php artisan test` passou com 134 testes e 531 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- As migrations incrementais de clientes, profissionais, categorias e serviços foram aplicadas no PostgreSQL local de desenvolvimento.
