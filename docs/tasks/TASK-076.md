# TASK-076 — Otimização de consultas

## Status

COMPLETED

## Objetivo

Reduzir consultas dos dashboards em caminhos medidos no PostgreSQL.

## Dependências

TASK-019 (dashboard Master) e TASK-071 (dashboard operacional e índice da Agenda).

## Escopo

Contagens do painel Master e lista de próximos atendimentos no painel da barbearia.

## Fora do escopo

Cache compartilhado, alterações de índices e benchmark de carga em produção.

## Regras de negócio

- As contagens continuam respeitando os filtros de registros excluídos e as categorias de empresa e usuário.
- A lista mantém os cinco próximos atendimentos do dia local em ordem de início e ID, incluindo o nome da unidade arquivada quando vinculada ao agendamento.

## Segurança e autorização

A consulta da barbearia continua autorizada pela policy de agendamentos e filtrada por tenant. As junções usam o ID da empresa e o ID da relação. No Master, a consulta de unidades mantém a operação global já prevista pelo painel.

## Arquivos relevantes

- `app/Filament/Widgets/MasterStatsOverview.php`
- `app/Services/Operations/OperationalOverview.php`
- `resources/views/filament/company/widgets/upcoming-appointments.blade.php`
- `tests/Feature/Filament/MasterPanelSmokeTest.php`
- `tests/Feature/Filament/OperationalDashboardTest.php`

## Critérios de aceitação

Reduzir as consultas medidas, preservando resultados, ordem, dia local e isolamento de empresas.

## Testes obrigatórios

Medir as consultas com a mesma massa de dados no PostgreSQL e executar regressão de autorização, isolamento, agenda e painel.

## Decisões técnicas

O Master usa agregações condicionais para ler empresas e usuários uma vez por tabela. O painel da barbearia carrega só os campos usados pelo widget em uma consulta, com junções pela chave composta. O índice por empresa e horário da TASK-071 atende à seleção do dia.

## Resultado

| Caminho medido | Antes | Depois |
|---|---:|---:|
| Contagens do widget Master | 5 | 3 |
| Próximos atendimentos com registros | 5 | 1 |

Medição por log de consultas com a mesma massa no PostgreSQL local. Os 14 testes focados passaram com 79 asserções. Pint, build e `git diff --check` passaram. A suíte completa passou com 342 testes e 2439 asserções no PostgreSQL.
