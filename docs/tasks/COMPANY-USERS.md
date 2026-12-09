# Usuários no painel da empresa

## Status

COMPLETED

## Objetivo

Permitir que a própria barbearia gerencie os usuários dela no painel da empresa, sem depender do Master.

## Dependências

Painel Filament da barbearia, `UserPolicy`, perfis e permissões (Spatie), vínculo usuário ↔ unidade (`branch_user`), limites de plano e convite por e-mail.

## Escopo

- Menu **Empresa → Usuários** (`/painel/{empresa}/usuarios`) com lista, busca, filtros por situação e perfil, criação e edição.
- Novo usuário recebe convite por e-mail para definir a própria senha. Ninguém digita senha por outra pessoa.
- Ação **Reenviar convite** enquanto o convite estiver pendente.
- Desativação pelo campo **Ativo**. Usuários não são excluídos.

## Fora do escopo

Exclusão definitiva, permissões avulsas por usuário e histórico de alterações de usuários.

## Regras de negócio

- A empresa vem sempre do contexto do tenant. O `tenant_id` enviado pelo formulário é ignorado.
- Só aparecem e só podem ser abertos usuários da empresa atual. Sem contexto, a consulta não retorna nada.
- Um perfil só pode ser atribuído por quem já tem todas as permissões dele (`Role::assignableBy`). O Gerente não atribui Proprietário.
- Um usuário só altera outro cujas permissões ele também tenha. O Gerente não edita o Proprietário.
- Ninguém edita a própria conta por este menu. Isso impede que alguém se desative ou remova o próprio perfil, e garante que sempre reste o Proprietário que fez a alteração.
- As unidades precisam ser da empresa atual. Sem unidades, o usuário tem acesso a todas.
- O e-mail só muda enquanto o convite estiver pendente, para evitar a tomada da conta por redefinição de senha.
- A criação respeita o limite de usuários do plano.

## Segurança e autorização

Acesso exige a permissão `users.manage` (Proprietário e Gerente). A regra fica na `UserPolicy` e na action `SaveCompanyUser`, independente do Filament. O convite de aceite passou a valer para qualquer usuário de empresa, não só para o Proprietário. Contas Master continuam recusadas.

## Arquivos relevantes

- `app/Filament/Company/Resources/Users/UserResource.php`
- `app/Actions/Users/SaveCompanyUser.php`
- `app/Actions/Users/SendUserInvitation.php`
- `app/Policies/UserPolicy.php`
- `app/Enums/Role.php`
- `app/Http/Controllers/Auth/AcceptInvitationController.php`
- `tests/Feature/Filament/CompanyUserPanelTest.php`

## Critérios de aceitação

- Proprietário e Gerente veem o menu. Recepcionista e Barbeiro recebem 403.
- Usuários e unidades de outra empresa retornam 404 ou erro de validação.
- Gerente não cria Proprietário nem edita Proprietário ou a si mesmo.
- O convite enviado pelo menu é aceito por um Barbeiro.
- Suíte completa passando no PostgreSQL.
