# TASK-086 — Expiração e liberação de horários

## Status

COMPLETED

## Objetivo

Liberar horários de reservas provisórias ao vencer o prazo de confirmação e registrar a expiração.

## Dependências

TASK-033, TASK-035, TASK-084, TASK-085, PostgreSQL e agendador do Laravel.

## Escopo

- Remover reservas vencidas da disponibilidade, dos lembretes e dos próximos atendimentos antes da próxima execução do agendador.
- Consolidar a expiração pelo comando `appointments:expire-reservations` ou durante o reaproveitamento do horário.
- Exibir **Expirado** na Agenda e registrar a transição no histórico.

## Fora do escopo

Envio de avisos ao cliente, cobranças e alterações no prazo de confirmação.

## Regras de negócio

A expiração se aplica a reservas agendadas com vencimento atingido. Reservas confirmadas, agendamentos sem prazo e reservas dentro do prazo são preservados. Link e pedido de lembrete pendentes são invalidados. O histórico registra a transição automática com motivo e sem operador, e a reserva retém seu prazo original.

## Segurança e autorização

A consulta e a transição ocorrem no contexto de cada empresa. A confirmação, a expiração e o reaproveitamento usam locks de linha e preservam a restrição PostgreSQL de sobreposição. A expiração deixa de permitir confirmação, alteração da reserva e início de atendimento.

## Arquivos relevantes

- `app/Actions/Appointments/ExpireAppointmentReservations.php`
- `app/Actions/Appointments/ChangeAppointmentStatus.php`
- `app/Services/Availability/FindAvailableSlots.php`
- `app/Services/Appointments/ReserveAppointmentSlot.php`
- `routes/console.php`
- `tests/Feature/Appointments/AppointmentConcurrencyTest.php`

## Critérios de aceitação

- A reserva perde a ocupação ao vencer, mesmo sem execução do Cron.
- Uma nova reserva consegue persistir o horário sem sobreposição e sem perder o histórico da anterior.
- O comando registra uma única expiração por reserva.
- A confirmação vencedora é preservada e links vencidos ou de reservas expiradas não aceitam confirmação.

## Testes obrigatórios

Validar disponibilidade antes e no vencimento, nova reserva antes do Cron, expiração idempotente, isolamento com duas empresas, proteção de reservas confirmadas e ordens concorrentes de confirmação e reaproveitamento no PostgreSQL.

## Decisões técnicas

A leitura da disponibilidade ignora reservas vencidas sem gravar alterações. A transação de escrita expira os registros vencidos que cruzam o novo horário antes de gravá-lo. O agendador consolida reservas vencidas a cada minuto. A reversão da migration requer tratamento prévio de registros e históricos com estado `expired`, que o banco preserva.

## Resultado

A migration foi aplicada no ambiente local. O comando aparece na agenda do Laravel com execução a cada minuto.

- 30 testes específicos e 331 asserções passaram no PostgreSQL. A suíte completa passou com 365 testes e 2686 asserções.
- Laravel Pint e `git diff --check` passaram.
