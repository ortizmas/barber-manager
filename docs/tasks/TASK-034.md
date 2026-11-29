# TASK-034 — Modelagem de agendamentos

## Status

COMPLETED

## Objetivo

Estabelecer a estrutura persistente dos agendamentos e suas relações com os cadastros da agenda.

## Dependências

Unidades, clientes, profissionais, serviços, contexto de tenant, PostgreSQL e permissões de agendamentos.

## Escopo

Migration incremental, modelo Eloquent, enum de estados, policy e testes de integridade e isolamento.

## Fora do escopo

Criação de agendamentos no painel ou portal, validação de disponibilidade e conflitos entre agendamentos, transições de atendimento, cancelamento, reagendamento e notificações.

## Regras de negócio

- Cada agendamento pertence a uma empresa e referencia uma unidade, um cliente, um profissional e um serviço da mesma empresa.
- O início e o término representam instantes em UTC. O término deve ser posterior ao início.
- O estado inicial é `scheduled`. Os demais estados representáveis são `confirmed`, `in_progress`, `completed`, `canceled` e `no_show`.
- O preço e a moeda acordados são armazenados no agendamento. Alterações no catálogo não alteram esses valores. O período gravado preserva a duração do atendimento.
- Referências continuam válidas após inativação de cadastros. A unidade removida logicamente permanece acessível pelo histórico.

## Segurança e autorização

O modelo usa o escopo de tenant existente e recebe a empresa pelo contexto. As chaves estrangeiras compostas impedem associações entre empresas. A policy exige vínculo ativo e `appointments.view` para leitura ou `appointments.manage` para criação e alteração. A policy não concede exclusão.

## Arquivos relevantes

- `app/Models/Appointment.php`
- `app/Enums/AppointmentStatus.php`
- `app/Policies/AppointmentPolicy.php`
- `database/migrations/2026_11_29_200012_create_appointments_table.php`
- `tests/Feature/Appointments/AppointmentTest.php`

## Critérios de aceitação

- Agendamentos persistem vínculos, estado, período e valor acordado com os tipos adequados.
- O PostgreSQL rejeita intervalos inválidos, estados desconhecidos, valores inválidos e referências fora da empresa.
- Consultas e autorização respeitam o tenant. Unidades removidas logicamente continuam legíveis no histórico.

## Testes obrigatórios

Cobrir autorização e isolamento com dois tenants, todas as referências cruzadas, registros sem contexto e constraints de período, estado e dados monetários no PostgreSQL.

## Decisões técnicas

Os horários usam timestamps interpretados em UTC, e o preço usa `numeric(12, 2)`. Índices compostos atendem consultas por unidade, profissional e cliente em um intervalo. A modelagem mantém a referência ao serviço e ao profissional separada do vínculo do catálogo para preservar o histórico após desvinculação.

## Resultado

- `php artisan test --filter=AppointmentTest` passou com 5 testes e 45 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- Build frontend não aplicável.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 164 testes e 734 asserções no PostgreSQL.
