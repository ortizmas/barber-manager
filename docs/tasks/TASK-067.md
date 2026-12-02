# TASK-067 — Notificações internas

## Status

COMPLETED

## Objetivo

Avisar a equipe no painel da barbearia quando um cliente agenda pelo portal público ou confirma uma reserva por link.

## Dependências

TASK-036 (calendário), TASK-039 (portal público), TASK-040 (confirmação) e notificações de banco de dados do Filament 5.

## Escopo

Sino com contador de não lidas, lista paginada, marcação de leitura e acesso à agenda.

## Fora do escopo

E-mail, WhatsApp, lembretes automáticos e alertas de outros módulos.

## Regras de negócio

- A reserva pública gravada no banco e a primeira confirmação por link geram avisos distintos.
- Os avisos mostram o horário da reserva no fuso da barbearia e um atalho para a agenda.
- Falhas de reserva e reenvios do mesmo link de confirmação não geram novos avisos.

## Segurança e autorização

Somente usuários ativos da própria empresa com permissão de visualizar a agenda recebem avisos. A caixa valida a permissão atual, o destinatário e o contexto de empresa para leitura e alteração. O conteúdo dispensa dados pessoais e tokens de confirmação.

## Arquivos relevantes

- `app/Actions/Appointments/NotifyAppointmentTeam.php`
- `app/Filament/Company/Livewire/AppointmentNotifications.php`
- `database/migrations/2026_12_01_200041_create_notifications_table.php`
- `tests/Feature/Booking/PublicBookingTest.php`
- `tests/Feature/Appointments/AppointmentConfirmationTest.php`

## Critérios de aceitação

O destinatário autorizado encontra o aviso no sino, pode marcá-lo como lido e abrir a agenda. Usuários externos ou sem permissão não leem nem alteram os avisos.

## Testes obrigatórios

Validar entrega, falhas, idempotência da confirmação, fuso, autorização e isolamento de leitura e alteração com dois tenants no PostgreSQL.

## Decisões técnicas

Os avisos são gravados na mesma transação do evento de agenda, no banco local. O painel utiliza o componente nativo do Filament e atualiza a lista ao abrir o sino, sem sondagem periódica.

## Resultado

Migration aplicada no banco local (lote 35). Os testes focados passaram com 15 testes e 189 asserções no PostgreSQL. Pint, build e `git diff --check` passaram. A suíte completa passou com 325 testes e 2222 asserções no PostgreSQL.
