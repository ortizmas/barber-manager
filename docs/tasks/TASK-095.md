# TASK-095 — Trilha de auditoria de operações críticas

## Status

PENDING

## Objetivo

Registrar quem fez o quê, quando e com quais valores antes e depois nas operações críticas, como exige o AGENTS.md.

## Dependências

Actions financeiras (FASE 06), usuários (COMPANY-USERS) e configurações (TASK-025).

## Escopo

- Tabela `audit_logs` com tenant, unidade, usuário, entidade, operação, valores anteriores e posteriores, contexto e data em UTC.
- Gravação pelas Actions de lançamentos financeiros, caixa, comissões, usuários, perfis e configurações da empresa.
- Consulta somente leitura no painel da empresa (permissão própria) e no Painel Master.

## Fora do escopo

Auditoria de leitura de dados e de agendamentos (já há histórico próprio).

## Regras de negócio

Registros de auditoria não podem ser editados nem excluídos pela aplicação. Gravação na mesma transação da operação.

## Segurança e autorização

Não gravar senhas, tokens ou segredos no diff. Isolamento por tenant na consulta. Nova permissão `audit.view`.

## Arquivos relevantes

- `app/Actions/FinancialEntries/`
- `app/Actions/CashSessions/`
- `app/Actions/Commissions/`
- `app/Actions/Users/`
- `app/Actions/Tenants/UpdateTenant.php`

## Critérios de aceitação

- Cada operação do escopo gera um registro com antes e depois.
- Um usuário sem `audit.view` não acessa a consulta.
- Uma empresa não vê registros de outra.

## Testes obrigatórios

Registro por operação, campos sensíveis ausentes, rollback sem registro órfão e isolamento com duas empresas.

## Origem

Revisão de escopo de 2026-12-08.
