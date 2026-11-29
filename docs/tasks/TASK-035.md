# TASK-035 — Prevenção de conflitos

## Status

COMPLETED

## Objetivo

Impedir agendamentos sobrepostos para o mesmo profissional, inclusive em gravações simultâneas.

## Dependências

Motor de disponibilidade, modelagem de agendamentos, PostgreSQL e permissões de horários e agendamentos.

## Escopo

Filtrar horários ocupados na consulta de disponibilidade, revalidar a escolha na gravação via Action e proteger inserções e alterações no banco.

## Fora do escopo

Interface de agenda, cancelamento e reagendamento como fluxos operacionais, notificações e capacidade compartilhada de unidades.

## Regras de negócio

- O mesmo profissional não pode ter dois agendamentos ocupantes sobrepostos, inclusive em unidades diferentes.
- Agendado, confirmado, em atendimento e concluído ocupam o período. Cancelado e não compareceu liberam o horário.
- Intervalos são semiabertos. Um atendimento pode começar no instante em que outro termina.
- Profissionais diferentes podem atender ao mesmo tempo. A unidade e o cliente não funcionam como recursos de capacidade exclusiva nesta tarefa.
- A gravação revalida o horário consultado, incluindo turno, serviço, profissional, bloqueios, agendamentos e cliente ativo da empresa. O preço é obtido do catálogo no servidor.

## Segurança e autorização

A Action autoriza `appointments.manage` e a consulta exige `schedules.view`. IDs são tratados no contexto do tenant, e o banco garante que o profissional pertence à empresa do agendamento.

## Arquivos relevantes

- `app/Actions/Appointments/BookAppointment.php`
- `app/Services/Availability/FindAvailableSlots.php`
- `app/Models/Appointment.php` e `app/Enums/AppointmentStatus.php`
- `database/migrations/2026_11_29_200013_prevent_appointment_overlaps.php`
- `tests/Feature/Appointments/AppointmentConflictTest.php`

## Critérios de aceitação

- A consulta exclui horários ocupados e preserva horários adjacentes.
- Uma escolha desatualizada recebe erro de validação ao tentar gravar.
- O PostgreSQL impede sobreposição em inserções, alterações ou reativações concorrentes, sem exigir extensões adicionais.
- A regra respeita o isolamento entre empresas.

## Testes obrigatórios

Fixar as regras de estado, os limites dos intervalos, o isolamento, a revalidação e a proteção na presença de gravações concorrentes no PostgreSQL.

## Decisões técnicas

A constraint de exclusão usa um intervalo numérico unitário com o ID global do profissional e um intervalo temporal semiaberto. Essa combinação usa os operadores nativos de intervalos do PostgreSQL e evita dependência de extensões. A migration falha se houver conflitos preexistentes, preservando os registros.

## Uso

Em contexto de empresa e com usuário autorizado, `BookAppointment::handle()` recebe os identificadores de unidade, cliente, profissional e serviço, seguidos do início como `CarbonImmutable`. Use o início devolvido por `FindAvailableSlots`. Se o horário já estiver ocupado, a Action devolve um erro de validação em `starts_at`.

## Resultado

- `php artisan test --filter='AppointmentConflictTest|AppointmentTest|FindAvailableSlotsTest'` passou com 20 testes e 97 asserções no PostgreSQL.
- O teste com duas conexões verificou a espera pela transação concorrente e a rejeição do conflito após o commit.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- Build frontend não aplicável.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 170 testes e 765 asserções no PostgreSQL.
