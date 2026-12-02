# TASK-070 — Lembretes automáticos

## Status

COMPLETED

## Objetivo

Enviar por e-mail lembretes de agendamento a clientes que autorizaram esse contato.

## Dependências

TASK-026 (cadastro de clientes), Agenda e fila de banco usada na TASK-068.

## Escopo

Autorização individual no cadastro do cliente, seleção periódica de reservas e processamento assíncrono da entrega.

## Fora do escopo

Disparo por WhatsApp, marketing, envio a clientes que apenas informaram um e-mail e personalização do prazo pelo painel.

## Regras de negócio

- Em **Clientes → Editar**, registre a autorização de lembretes após o aceite do cliente. Alterar o endereço revoga o aceite anterior.
- A rotina roda a cada cinco minutos e seleciona reservas agendadas ou confirmadas com início nas próximas 24 horas, considerando apenas empresas e clientes ativos.
- Cada reserva gera um lembrete por versão. Reagendar invalida o job anterior, e cancelamentos, revogações e horários já iniciados são descartados na entrega.
- A mensagem apresenta barbearia, unidade e horário local.

## Segurança e autorização

Somente usuários com permissão de cadastro podem alterar a autorização do cliente. O job carrega o ID da empresa, restaura o contexto, consulta o agendamento no tenant e revalida o destinatário antes do envio. O payload da fila dispensa endereço de e-mail e dados pessoais do cliente.

## Arquivos relevantes

- `app/Actions/Appointments/QueueAppointmentReminders.php`
- `app/Jobs/SendAppointmentReminder.php`
- `app/Notifications/AppointmentReminder.php`
- `database/migrations/2026_12_01_200044_add_appointment_email_reminders.php`
- `routes/console.php`

## Critérios de aceitação

Só a reserva elegível tem job. Repetir a seleção ou processar novamente um job já enviado mantém um único lembrete. A entrega é descartada se o agendamento ou a autorização deixou de ser válido.

## Testes obrigatórios

Validar em PostgreSQL a fila real de banco, rollback, repetição do comando e do job, alteração de autorização, expiração, reagendamento e isolamento entre empresas. Exercitar a mensagem com transporte em memória.

## Decisões técnicas

A marcação da reserva e a gravação do job ocorrem em uma transação na mesma conexão PostgreSQL. A entrega serializa pelo registro da reserva e grava a data de envio. Uma falha ambígua após aceitação pelo SMTP pode gerar um reenvio na próxima tentativa.

O servidor deve executar `php artisan schedule:run` pelo Cron a cada minuto e processar a fila `database` em lotes com `php artisan queue:work database --stop-when-empty --max-time=50`. O comando de seleção é `php artisan appointments:queue-reminders`. A entrega real depende do transporte de e-mail configurado.

## Resultado

Migration aplicada no PostgreSQL local e frequência de cinco minutos conferida com `php artisan schedule:list`. Os testes focados passaram com 38 testes e 409 asserções no PostgreSQL. Pint, build e `git diff --check` passaram. A suíte completa passou com 332 testes e 2298 asserções no PostgreSQL. A entrega foi testada em memória, sem e-mail real.
