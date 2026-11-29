# TASK-027 — Cadastro de profissionais

## Status

COMPLETED

## Objetivo

Cadastrar, consultar e atualizar profissionais no painel da barbearia.

## Dependências

Painel da barbearia, contexto de tenant e permissões `professionals.view` e `professionals.manage`.

## Escopo

Listagem paginada, busca por nome, telefone e e-mail, filtro por situação, cadastro, edição, inativação e reativação.

## Fora do escopo

Vínculos com contas de acesso, unidades e serviços, horários, comissões e exclusão de registros.

## Regras de negócio

Nome obrigatório, contatos opcionais e profissional ativo por padrão. A inativação preserva o registro.

## Segurança e autorização

A policy exige vínculo ativo com a empresa do contexto e a permissão correspondente. A empresa é determinada pelo contexto no servidor. O escopo global restringe consultas e resolução de registros.

## Arquivos relevantes

- `app/Models/Professional.php`
- `app/Actions/Professionals/SaveProfessional.php`
- `app/Policies/ProfessionalPolicy.php`
- `app/Filament/Company/Resources/Professionals/`
- `database/migrations/2026_11_29_200006_create_professionals_table.php`
- `tests/Feature/Filament/ProfessionalPanelTest.php`

## Critérios de aceitação

- Usuários com permissão de leitura podem consultar e buscar profissionais da própria empresa.
- Usuários com permissão de gestão podem cadastrar, editar, inativar e reativar.
- Dados inválidos e tentativas de acesso cruzado são rejeitados no backend, inclusive em atualizações Livewire.

## Testes obrigatórios

Validar o fluxo no PostgreSQL com dois tenants, permissões de leitura e gestão, revogação, manipulação de IDs, dados inválidos e ausência de contexto.

## Decisões técnicas

O profissional é um cadastro operacional independente do usuário do painel. A validação dos dados de contato é compartilhada com o cadastro de clientes.

## Resultado

- Testes de profissionais e regressão de clientes no PostgreSQL: 9 testes, 75 asserções.
- Laravel Pint passou com `./vendor/bin/pint --dirty`.
- `npm run build` passou com Node ARM64 e exibiu aviso sobre o pacote opcional `fontaine`.
- `php artisan test` passou com 120 testes e 410 asserções no PostgreSQL.
- `git diff --check` passou.
