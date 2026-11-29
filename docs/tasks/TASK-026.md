# TASK-026 — Cadastro de clientes

## Status

COMPLETED

## Objetivo

Cadastrar, consultar, atualizar e inativar clientes no painel da barbearia.

## Dependências

Painel da barbearia, `TenantContext`, `BelongsToTenant` e permissões existentes `customers.view` e `customers.manage`.

## Escopo

Listagem paginada com busca por nome, telefone e e-mail, filtro por situação e formulário de cadastro e edição.

## Fora do escopo

Portal do cliente, agendamentos, comunicações, importações, exportações e exclusão de registros.

## Regras de negócio

- Nome é obrigatório. Telefone e e-mail são opcionais e validados quando preenchidos.
- O cliente nasce ativo por padrão. A edição permite inativar e reativar o registro.
- Contatos podem ser compartilhados por clientes. O cadastro coleta somente nome, telefone, e-mail e situação.

## Segurança e autorização

O escopo global limita consultas à própria empresa. A policy exige vínculo ativo e a permissão correspondente, inclusive nas requisições Livewire. O modelo obtém a empresa do contexto no cadastro e ignora identificadores enviados no formulário.

## Arquivos relevantes

- `app/Models/Customer.php`
- `app/Actions/Customers/SaveCustomer.php`
- `app/Policies/CustomerPolicy.php`
- `app/Filament/Company/Resources/Customers/`
- `database/migrations/2026_11_29_200005_create_customers_table.php`
- `tests/Feature/Filament/CustomerPanelTest.php`

## Critérios de aceitação

- Usuário autorizado pode listar, buscar, cadastrar e editar conforme suas permissões.
- Dados inválidos são rejeitados antes de gravar.
- Consultas, buscas e edição respeitam o tenant mesmo quando a requisição é Livewire.
- Identificadores recebidos no formulário não alteram a empresa do cliente.

## Testes obrigatórios

Exercitar listagem e busca com dois tenants, cadastro, edição, inativação, validação, ausência de contexto, revogação de permissão e tentativa de acessar ou alterar registros de outra empresa.

## Decisões técnicas

O recurso é registrado no painel da barbearia. A rota de atualização do Livewire executa o middleware existente durante toda a requisição para manter o contexto até as consultas e gravações. Ao terminar, a migração acrescenta a tabela `customers` com chave estrangeira restritiva e índice composto por empresa e nome.

## Resultado

- `php artisan test --filter=CustomerPanelTest` passou com 4 testes e 32 asserções no PostgreSQL.
- `php artisan test` passou com 115 testes e 367 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64, com aviso sobre a dependência opcional `fontaine`.
