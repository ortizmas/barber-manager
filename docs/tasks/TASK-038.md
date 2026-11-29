# TASK-038 — Cancelamento e reagendamento

## Status

COMPLETED

## Objetivo

Cancelar ou reagendar reservas pelo calendário administrativo, com revalidação da disponibilidade e registro de histórico.

## Dependências

Calendário, motor de disponibilidade, prevenção de conflitos e fluxo de atendimento.

## Escopo

Cancelamento com motivo e reagendamento para uma data, unidade, profissional e horário disponíveis. Registro do operador e dos dados anteriores e posteriores.

## Fora do escopo

Cancelamento pelo portal, notificações, cobrança, reembolso e nova confirmação automática.

## Regras de negócio

- Somente agendamentos agendados ou confirmados podem ser cancelados ou reagendados.
- O cancelamento exige motivo de até 255 caracteres, mantém o registro e libera o horário.
- O reagendamento mantém o mesmo agendamento, cliente, serviço, preço, moeda e duração acordados. A confirmação anterior perde validade e a reserva volta a ficar agendada.
- A disponibilidade ignora apenas o agendamento em edição. O novo intervalo precisa caber no turno, respeitar bloqueios e outras reservas e começar no futuro ou no instante da consulta.
- Reagendar para a mesma unidade, profissional e início é rejeitado. Se a operação falhar, o horário original é preservado.
- A mudança e seu histórico são gravados na mesma transação.

## Segurança e autorização

A agenda requer `appointments.view`, e os dois comandos exigem `appointments.manage`. A consulta de horários requer `schedules.view`. Referências e buscas respeitam o tenant. O PostgreSQL continua impedindo sobreposições concorrentes.

## Arquivos relevantes

- `app/Actions/Appointments/ChangeAppointmentStatus.php` e `app/Actions/Appointments/RescheduleAppointment.php`
- `app/Services/Appointments/ReserveAppointmentSlot.php` e `app/Services/Availability/FindAvailableSlots.php`
- `app/Models/AppointmentReschedule.php` e `app/Models/AppointmentStatusChange.php`
- `app/Filament/Company/Pages/AppointmentCalendar.php` e sua view
- `database/migrations/2026_11_29_200015_add_appointment_reschedule_history.php`

## Critérios de aceitação

- Gestores conseguem cancelar e reagendar reservas pelo calendário.
- O cancelamento libera o horário e guarda o motivo.
- O reagendamento preserva as condições acordadas, libera o intervalo anterior e ocupa somente o novo.
- Horário indisponível, estados finais, permissões insuficientes e IDs externos são rejeitados sem alteração parcial.

## Testes obrigatórios

Validar os dois fluxos no painel, a integridade do histórico, o isolamento, estados inválidos e a preservação da reserva diante de falhas e conflitos no PostgreSQL.

## Decisões técnicas

O cancelamento usa o histórico de estados existente. O reagendamento usa histórico próprio para preservar os dois períodos, estados, unidades e profissionais. Ambos bloqueiam a linha do agendamento durante a alteração.

## Resultado

- `php artisan test --filter='AppointmentCalendarTest|AppointmentConflictTest|ChangeAppointmentStatusTest|FindAvailableSlotsTest'` passou com 33 testes e 196 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `git diff --check` e a compilação dos templates Blade passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 188 testes e 909 asserções no PostgreSQL.
