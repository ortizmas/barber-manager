# TASK-036 — Calendário administrativo

## Status

COMPLETED

## Objetivo

Consultar e criar agendamentos na agenda administrativa da barbearia.

## Dependências

Painel Filament, motor de disponibilidade, agendamentos, prevenção de conflitos e permissões de agenda.

## Escopo

Visões diária e semanal, navegação por período, filtros por data, unidade, profissional e situação, e criação de agendamentos a partir de horários disponíveis.

## Fora do escopo

Fluxo de atendimento, cancelamento, reagendamento, arrastar horários, portal público e notificações externas.

## Regras de negócio

- O calendário exibe o período no fuso da empresa. A semana começa na segunda-feira.
- Um agendamento que atravessa a meia-noite aparece em todos os dias locais que intersecta, respeitando os limites do intervalo.
- Os filtros incluem referências históricas da própria empresa, e o formulário de criação oferece cadastros ativos.
- A criação requer data, unidade, cliente, serviço, profissional e um horário calculado pelo motor. A Action existente revalida o horário e grava o valor do catálogo.

## Segurança e autorização

Consulta exige `appointments.view` em todas as requisições, inclusive Livewire. A criação exige `appointments.manage` e acesso ao motor de disponibilidade via `schedules.view`. Buscas de opções e consultas de agenda usam o contexto da empresa.

## Arquivos relevantes

- `app/Filament/Company/Pages/AppointmentCalendar.php`
- `resources/views/filament/company/pages/appointment-calendar.blade.php`
- `app/Services/Appointments/ListCalendarAppointments.php`
- `app/Actions/Appointments/BookAppointment.php`
- `tests/Feature/Filament/AppointmentCalendarTest.php`

## Critérios de aceitação

- A agenda mostra os agendamentos da empresa em visões diária e semanal, com horários no fuso local.
- Navegação, filtros e paginação preservam o escopo multi-tenant.
- Usuário autorizado consegue gravar um agendamento a partir de uma opção válida. Escolhas obsoletas mostram erro no formulário.
- Usuário de leitura consegue consultar a agenda, com a criação reservada aos perfis autorizados.

## Testes obrigatórios

Validar consulta e criação pelo painel, filtros, limites de dia e semana, revogação de permissões em Livewire e tentativas de acesso entre empresas.

## Decisões técnicas

A agenda usa uma página Filament e consulta paginada por interseção de intervalos. O seletor de horário mantém o instante UTC para evitar ambiguidades de conversão.

## Resultado

- `php artisan test --filter=AppointmentCalendarTest` passou com 6 testes e 55 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `git diff --check` e a compilação dos templates Blade passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- `php artisan test` passou com 176 testes e 820 asserções no PostgreSQL.
