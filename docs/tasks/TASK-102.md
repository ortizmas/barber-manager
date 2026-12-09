# TASK-102 — Limpeza periódica de dados técnicos

## Status

PENDING

## Objetivo

Evitar crescimento sem limite das tabelas técnicas no banco.

## Dependências

TASK-090.

## Escopo

- Agendar `model:prune`, `queue:prune-failed`, `auth:clear-resets` e a limpeza de sessões e cache no banco.
- Avaliar `MassPrunable` para recibos de webhook e outros registros técnicos com retenção definida.

## Fora do escopo

Retenção de dados de negócio (TASK-096 e decisão jurídica).

## Regras de negócio

Nenhum registro financeiro, histórico ou de auditoria é apagado. Prazos configuráveis.

## Segurança e autorização

A limpeza roda sem contexto de tenant apenas em tabelas técnicas globais.

## Arquivos relevantes

- `routes/console.php`
- `app/Models/StripeWebhookReceipt.php`
- `config/`

## Critérios de aceitação

- Os comandos aparecem em `schedule:list`.
- Registros fora do prazo somem e os dentro do prazo ficam.

## Testes obrigatórios

Prune com registros antes e depois do prazo.

## Origem

Revisão de escopo de 2026-12-08.
