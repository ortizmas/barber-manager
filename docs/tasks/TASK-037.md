# TASK-037 — Fluxo de atendimento

## Status

COMPLETED

## Objetivo

Operar o atendimento dos agendamentos pelo calendário administrativo e registrar as mudanças de situação.

## Dependências

Agenda administrativa, modelo de agendamentos, prevenção de conflitos e permissões de agendamentos.

## Escopo

Iniciar atendimento, concluir atendimento, registrar não comparecimento e gravar histórico de transições.

## Fora do escopo

Confirmação de agendamentos, cancelamento, reagendamento, pagamento, comissões, notificações externas e consulta administrativa do histórico de auditoria.

## Regras de negócio

- Um agendamento agendado ou confirmado pode entrar em atendimento ou ser marcado como não compareceu.
- A ausência só pode ser registrada a partir do início agendado. É possível iniciar um atendimento antes da hora marcada quando o cliente já está presente.
- Apenas um atendimento iniciado pode ser concluído. Concluído, cancelado e não compareceu são estados finais para este fluxo.
- A atualização e o registro do histórico são gravados na mesma transação. O histórico conserva estado anterior, novo estado, operador, empresa, unidade e instante UTC.

## Segurança e autorização

A agenda continua exigindo `appointments.view`. As transições exigem `appointments.manage` e vínculo ativo com a empresa. O backend consulta e bloqueia a linha do agendamento no escopo do tenant, revalida a transição e registra o operador autenticado.

## Arquivos relevantes

- `app/Actions/Appointments/ChangeAppointmentStatus.php`
- `app/Models/Appointment.php` e `app/Models/AppointmentStatusChange.php`
- `app/Enums/AppointmentStatus.php`
- `app/Filament/Company/Pages/AppointmentCalendar.php`
- `resources/views/filament/company/pages/appointment-calendar.blade.php`
- `database/migrations/2026_11_29_200014_create_appointment_status_changes_table.php`
- `tests/Feature/Appointments/ChangeAppointmentStatusTest.php` e `tests/Feature/Filament/AppointmentCalendarTest.php`

## Critérios de aceitação

- Usuários autorizados executam as ações válidas pelo calendário, e a situação é atualizada.
- Transições inválidas, prematuras, repetidas ou de outra empresa são rejeitadas no servidor.
- Cada mudança efetiva tem um registro de auditoria, com referências protegidas.
- Registrar ausência libera o horário para o motor de disponibilidade. Concluir atendimento preserva o período como ocupado.

## Testes obrigatórios

Validar transições, histórico, reversão em caso de falha, estados finais, horário mínimo da ausência, autorização e isolamento no PostgreSQL e pelo Livewire.

## Decisões técnicas

O bloqueio de linha serializa mudanças no mesmo agendamento. Agendamento e unidade no histórico usam chaves compostas. O operador é gravado a partir da sessão autorizada e preservado como identidade histórica.

## Resultado

- `php artisan test --filter='ChangeAppointmentStatusTest|AppointmentCalendarTest'` passou com 13 testes e 105 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `git diff --check` e a compilação dos templates Blade passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 183 testes e 870 asserções no PostgreSQL.
