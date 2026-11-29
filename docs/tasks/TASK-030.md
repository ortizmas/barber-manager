# TASK-030 — Relacionamento entre profissionais e serviços

## Status

COMPLETED

## Objetivo

Definir quais serviços cada profissional pode realizar na própria barbearia.

## Dependências

TASK-027, TASK-029, painel da barbearia e contexto de tenant.

## Escopo

Selecionar, consultar e remover vínculos no formulário de profissionais. Expor a relação nos dois modelos.

## Fora do escopo

Agendamento, horários, preços por profissional, comissões e edição de vínculos na tela de serviços.

## Regras de negócio

- Um profissional pode estar associado a zero ou mais serviços. Um serviço pode ter vários profissionais.
- A lista enviada substitui os vínculos atuais. Uma lista vazia remove todos, e a ausência do campo preserva os vínculos.
- Inativar um serviço ou profissional preserva os vínculos. O formulário identifica os serviços inativos.
- A gravação do profissional e dos vínculos é atômica.

## Segurança e autorização

A gestão requer `professionals.manage` e `services.view`. O contexto determina a empresa. Os IDs passam por validação escopada, e o PostgreSQL exige que ambos os registros pertençam ao tenant informado na tabela intermediária.

## Arquivos relevantes

- `app/Actions/Professionals/SaveProfessional.php`
- `app/Models/Professional.php` e `app/Models/Service.php`
- `app/Filament/Company/Resources/Professionals/ProfessionalResource.php`
- `database/migrations/2026_11_29_200009_create_professional_service_table.php`
- `tests/Feature/Filament/ProfessionalPanelTest.php`

## Critérios de aceitação

- Gestores podem selecionar serviços ao cadastrar ou editar um profissional e remover vínculos.
- Serviços de outra empresa e IDs inválidos são rejeitados sem alteração parcial.
- O banco rejeita pares de empresas diferentes e vínculos duplicados.
- Cadastros anteriores funcionam com lista vazia e chamadas sem o campo preservam os vínculos existentes.

## Testes obrigatórios

Validar sincronização pelo painel, preservação e remoção de vínculos, autorização, tentativas de vínculos entre empresas e integridade no PostgreSQL.

## Decisões técnicas

A tabela intermediária usa chaves estrangeiras compostas. A Action serializa atualizações concorrentes de vínculos do mesmo profissional com bloqueio de linha.

## Resultado

- `php artisan test --filter=ProfessionalPanelTest` passou com 9 testes e 81 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration de relacionamento foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 138 testes e 569 asserções no PostgreSQL.
