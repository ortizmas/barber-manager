# Acesso do Master em modo suporte

## Status

COMPLETED

## Objetivo

Permitir que um Master autorizado ajude uma empresa dentro do painel dela com as permissões de uma conta ativa selecionada.

## Dependências

Painéis Filament Master e da barbearia, autorização de empresas, sessões web, PostgreSQL e controle de acesso por assinatura.

## Escopo

- Iniciar o suporte na lista de empresas com usuário e motivo obrigatório.
- Exibir a faixa de suporte e permitir o retorno ao Master.
- Exibir no Master os 20 acessos de suporte mais recentes por empresa.

## Fora do escopo

Chamados de suporte, chat e notificações externas.

## Regras de negócio

A sessão dura até 30 minutos. Ao encerrar pelo painel, o Master retorna à lista de empresas. Após expiração ou revogação, é necessário entrar novamente. O histórico registra empresa, Master, usuário, motivo, início, expiração e encerramento.

## Segurança e autorização

O Master precisa estar ativo e ter a permissão `tenants.manage`. A conta selecionada precisa estar ativa e vinculada à empresa. As permissões da conta, os módulos do plano e as regras de acesso da assinatura continuam valendo. O histórico impede a exclusão definitiva da empresa pelo Master e segue disponível após exclusão lógica.

## Arquivos relevantes

- `app/Services/Support/CompanySupport.php`
- `app/Http/Middleware/EnsureCompanySupportSession.php`
- `app/Filament/Resources/Tenants/Tables/TenantsTable.php`
- `tests/Feature/Filament/CompanySupportTest.php`

## Critérios de aceitação

- Um Master autorizado entra em uma empresa com uma conta ativa e motivo registrado.
- O Master vê o contexto e o horário de expiração durante o atendimento.
- Ao encerrar, o Master retorna ao painel de origem e o histórico registra o encerramento.

## Testes obrigatórios

Cobrir entrada, histórico, encerramento, expiração, revogação de permissão, conta inativa, perfis da empresa, teste expirado e isolamento entre duas empresas.

## Decisões técnicas

A troca de identidade usa a guarda web existente e regenera a sessão. O backend verifica o registro de suporte a cada requisição web pertinente, incluindo atualizações Livewire.

## Resultado

- A migration aditiva foi aplicada no banco local de desenvolvimento.
- Os 7 testes do modo suporte passaram no PostgreSQL, com 86 asserções.
- O Laravel Pint, a checagem do diff e o build com Node ARM64 passaram.
- A suíte completa passou no PostgreSQL com 357 testes e 2603 asserções, com 1 GB de memória para o PHP.
