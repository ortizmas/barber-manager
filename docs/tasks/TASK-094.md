# TASK-094 — Cancelamento e reagendamento pelo cliente

## Status

PENDING

## Objetivo

Deixar o cliente cancelar e reagendar pelo link do agendamento, dentro de um prazo definido pela empresa.

## Dependências

TASK-038, TASK-039, TASK-040 e TASK-084.

## Escopo

- Configuração por empresa da antecedência mínima para cancelar e reagendar.
- Ação de cancelar no link existente, com confirmação explícita.
- Reagendamento com escolha de novo horário pelo motor de disponibilidade.
- Registro no histórico com origem "cliente".

## Fora do escopo

Multa por cancelamento tardio e reembolso de sinal.

## Regras de negócio

Reutilizar as Actions de cancelamento e reagendamento. Fora do prazo, o link orienta o cliente a falar com a barbearia. Agendamentos iniciados, concluídos ou expirados não podem ser alterados.

## Segurança e autorização

O token do link continua sendo a única credencial. Rate limiting, CSRF e verificação de que o agendamento pertence à empresa do slug.

## Arquivos relevantes

- `app/Http/Controllers/AppointmentConfirmationController.php`
- `app/Actions/Appointments/`
- `resources/views/booking/confirm.blade.php`

## Critérios de aceitação

- O cliente cancela ou reagenda dentro do prazo, e a Agenda mostra a mudança.
- Fora do prazo, as ações não aparecem e o backend recusa.

## Testes obrigatórios

Dentro e fora do prazo, token inválido, outra empresa, estados não alteráveis e concorrência com reserva do mesmo horário no PostgreSQL.

## Origem

Revisão de escopo de 2026-12-08.
