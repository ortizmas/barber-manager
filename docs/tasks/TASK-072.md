# TASK-072 — Relatórios gerenciais

## Status

COMPLETED

## Objetivo

Permitir que a gestão consulte o volume e os resultados dos agendamentos por período e unidade.

## Dependências

TASK-034 (agendamentos), TASK-050 (filtros dos relatórios financeiros) e TASK-071 (índice de agendamentos por empresa e horário).

## Escopo

Página **Agendamentos → Relatórios gerenciais** com período, unidade, agrupamento, totais e detalhamento paginado por profissional ou serviço.

## Fora do escopo

Exportações, comparativos históricos e alterações nas fórmulas dos relatórios financeiros.

## Regras de negócio

- As datas inicial e final são inclusivas no fuso da barbearia, usando o horário de início da reserva.
- A tela abre do primeiro dia do mês até hoje, agrupada por profissional.
- O total inclui todos os agendamentos do período. Concluídos, cancelados e ausências têm contadores próprios.
- A unidade opcional inclui unidades arquivadas da empresa para consultas históricas.
- As linhas são ordenadas pelo volume de agendamentos, com desempate por nome e ID.

## Segurança e autorização

A página e a consulta exigem `appointments.view` e `reports.view`. O backend valida a empresa da unidade e restringe agendamentos e relacionamentos à empresa atual. O detalhamento é agregado por profissional ou serviço.

## Arquivos relevantes

- `app/Services/Reports/AppointmentReport.php`
- `app/Services/Reports/ReportPeriod.php`
- `app/Filament/Company/Pages/ManagementReports.php`
- `resources/views/filament/company/pages/management-reports.blade.php`
- `tests/Feature/Filament/ManagementReportPanelTest.php`

## Critérios de aceitação

As duas formas de agrupamento refletem os totais corretos, os filtros respeitam o fuso e a unidade, e identificadores externos ou acesso sem permissão são rejeitados.

## Testes obrigatórios

Validar os limites UTC do dia local, agrupamento, unidade, estados, permissões em GET e Livewire e isolamento no PostgreSQL. Reexecutar os testes dos relatórios financeiros para verificar o reúso dos filtros.

## Decisões técnicas

As duas páginas compartilham a definição dos filtros de período e unidade. As contagens e agrupamentos são executados no PostgreSQL. O detalhamento usa paginação simples de 25 linhas e o índice já disponível da TASK-071.

## Resultado

Os testes focados passaram com 13 testes e 137 asserções no PostgreSQL. Pint, build e `git diff --check` passaram. A suíte completa passou com 337 testes e 2363 asserções no PostgreSQL.
