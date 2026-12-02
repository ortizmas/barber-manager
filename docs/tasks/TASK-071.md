# TASK-071 — Dashboard operacional

## Status

COMPLETED

## Objetivo

Mostrar a situação da operação na página inicial do painel da barbearia.

## Dependências

TASK-023 (painel da barbearia), TASK-036 (Agenda) e TASK-046 (caixa).

## Escopo

Cartões de agendamentos, atendimentos concluídos, cancelamentos e ausências, caixas abertos e uma lista de até cinco próximos atendimentos do dia. Os atalhos abrem a Agenda e a página de caixas.

## Fora do escopo

Relatórios gerenciais, séries históricas, filtros por período ou unidade e exportações.

## Regras de negócio

- Os indicadores de agenda consideram o dia local pelo horário de início da reserva, com limites convertidos para UTC. O total inclui todas as situações.
- Os próximos atendimentos incluem reservas agendadas ou confirmadas a partir do horário atual até o fim do dia, em ordem de início e ID.
- O cartão de caixa usa o total atual de sessões abertas da empresa, independentemente da data de abertura.

## Segurança e autorização

A agenda e o caixa usam as policies correspondentes em cada leitura, inclusive no Livewire. As consultas aplicam o escopo da empresa atual. A lista mostra apenas as informações operacionais exibidas na Agenda.

## Arquivos relevantes

- `app/Services/Operations/OperationalOverview.php`
- `app/Filament/Company/Widgets/OperationalStats.php`
- `app/Filament/Company/Widgets/UpcomingAppointments.php`
- `resources/views/filament/company/widgets/upcoming-appointments.blade.php`
- `database/migrations/2026_12_01_200045_index_appointments_by_tenant_and_start.php`

## Critérios de aceitação

Os cartões mostram os totais corretos, e a lista exibe somente os cinco primeiros atendimentos elegíveis ou um estado vazio. Cada perfil vê apenas os indicadores autorizados da própria empresa.

## Testes obrigatórios

Validar limites do dia no fuso da barbearia, estados da agenda, ordenação, limite de resultados, caixas abertos e fechados, permissões independentes e isolamento no PostgreSQL.

## Decisões técnicas

Usar widgets nativos do Filament sem atualização periódica e um índice de agendamentos por empresa, início e ID. A lista carrega as relações junto da consulta para evitar N+1.

## Resultado

Migration aplicada no PostgreSQL local. Os testes focados passaram com 32 testes e 230 asserções. Pint, build e `git diff --check` passaram. A suíte completa passou com 334 testes e 2331 asserções no PostgreSQL.
