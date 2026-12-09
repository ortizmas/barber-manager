# TASK-103 — Agenda visual em grade

## Status

PENDING

## Objetivo

Mostrar a agenda como grade de horários por profissional, com clique no horário livre para agendar.

## Dependências

TASK-036 e TASK-033.

## Escopo

- Visão diária em colunas por profissional e linhas de 15 minutos, no fuso da empresa.
- Clique em horário livre abre o agendamento já preenchido.
- Manter a lista atual como visão alternativa e no celular.

## Fora do escopo

Arrastar e soltar para reagendar.

## Regras de negócio

Os dados vêm de `ListCalendarAppointments` e do motor de disponibilidade. Nenhuma regra nova na página.

## Segurança e autorização

As ações continuam autorizadas pelas policies existentes.

## Arquivos relevantes

- `app/Filament/Company/Pages/AppointmentCalendar.php`
- `resources/views/filament/company/pages/appointment-calendar.blade.php`
- `app/Services/Appointments/ListCalendarAppointments.php`

## Critérios de aceitação

- A recepção vê o dia por profissional e agenda clicando no horário.
- A visão funciona nos temas claro e escuro.

## Testes obrigatórios

Renderização com agendamentos e bloqueios, filtros e permissões.

## Origem

Revisão de escopo de 2026-12-08.
