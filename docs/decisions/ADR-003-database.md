# ADR-003 — Banco de dados MySQL 8

- **Status:** Substituído por [ADR-005](ADR-005-postgresql.md) (PostgreSQL)
- **Data:** 2026-11-29

> Esta decisão foi **substituída** em 2026-11-29 pela ADR-005, que adota **PostgreSQL**.
> O conteúdo abaixo é mantido como registro histórico.

## Contexto

Necessidade de banco relacional confiável, compatível com a Hostinger Premium e com o Laravel 13,
suportando transações e locks para prevenção de conflitos na agenda.

## Decisão

Usar **MySQL 8** (ou MariaDB compatível) como banco principal.

- Desenvolvimento local: container Docker `mysql:8.0` em `127.0.0.1:3307` (isolado de instalações
  pré-existentes).
- Valores monetários em `DECIMAL` (nunca `FLOAT`).
- Testes críticos de banco e **concorrência** devem rodar em MySQL/MariaDB, **não apenas SQLite**.
- Prevenção de conflitos/race conditions via transações e locks compatíveis com MySQL/MariaDB.

## Consequências

- **Positivas:** comportamento de produção fiel aos testes; suporte a locks transacionais.
- **Negativas:** ambiente de testes exige uma instância MySQL (evitar depender só de SQLite).
