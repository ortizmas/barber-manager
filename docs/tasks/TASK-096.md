# TASK-096 — Anonimização de clientes e exportação de dados do titular (LGPD)

## Status

PENDING

## Objetivo

Atender pedidos de eliminação e de acesso de clientes sem quebrar o histórico financeiro.

## Dependências

TASK-075 e TASK-095.

## Escopo

- Action que anonimiza um cliente: nome, telefone, e-mail e preferências substituídos, vínculos financeiros e de agendamento preservados.
- Exportação dos dados de um cliente em arquivo para atender o pedido de acesso.
- Ação no cadastro de clientes, com confirmação e registro na auditoria.

## Fora do escopo

Matriz de retenção jurídica e eliminação automática por prazo (dependem de decisão jurídica).

## Regras de negócio

A anonimização é irreversível e exige confirmação explícita. Registros financeiros continuam íntegros, sem dados pessoais.

## Segurança e autorização

Permissão própria (`customers.anonymize`), restrita à empresa do cliente. A exportação segue o controle de exportações existente.

## Arquivos relevantes

- `app/Actions/Customers/`
- `app/Models/Customer.php`
- `app/Services/Reports/ExportReportCsv.php`
- `docs/tasks/TASK-075.md`

## Critérios de aceitação

- Após anonimizar, nenhum dado pessoal do cliente aparece em telas, relatórios ou exportações.
- Totais financeiros não mudam.

## Testes obrigatórios

Anonimização, totais preservados, permissão, outra empresa e exportação do titular.

## Origem

Revisão de escopo de 2026-12-08.
