# TASK-097 — Vários serviços no mesmo agendamento

## Status

PENDING

## Objetivo

Permitir agendar combos, como corte e barba, em um único atendimento.

## Dependências

TASK-029, TASK-033, TASK-034, TASK-035, TASK-047 e TASK-048.

## Escopo

- Tabela de itens do agendamento com serviço, preço e duração acordados.
- Migração dos agendamentos atuais para um item cada.
- Motor de disponibilidade com a soma das durações e profissional habilitado em todos os serviços.
- Portal, Agenda, pagamento, comissão e relatórios por item.

## Fora do escopo

Pacotes com preço promocional (pode usar cupons).

## Regras de negócio

O preço total é a soma dos itens. A comissão é calculada por item. A constraint de sobreposição continua valendo sobre o intervalo total.

## Segurança e autorização

Todos os itens pertencem à mesma empresa, com chaves compostas por tenant.

## Arquivos relevantes

- `app/Models/Appointment.php`
- `app/Services/Availability/FindAvailableSlots.php`
- `app/Services/Appointments/ReserveAppointmentSlot.php`
- `app/Actions/Commissions/`
- `app/Services/Reports/`

## Critérios de aceitação

- Um agendamento com dois serviços ocupa a duração somada e gera pagamento e comissões corretos.
- Agendamentos antigos continuam funcionando após a migração.

## Testes obrigatórios

Disponibilidade com soma de durações, profissional sem um dos serviços, concorrência no PostgreSQL, comissão por item, migração e isolamento.

## Origem

Revisão de escopo de 2026-12-08.
