# ADR-005 — Banco de dados PostgreSQL

- **Status:** Aceito
- **Data:** 2026-11-29
- **Substitui:** [ADR-003](ADR-003-database.md) (MySQL 8)

## Contexto

A ADR-003 havia definido **MySQL 8** como banco principal, em função da compatibilidade com a
hospedagem compartilhada inicialmente escolhida (Hostinger Premium). Por decisão do responsável pelo
produto, o projeto passa a adotar **PostgreSQL** tanto em desenvolvimento quanto em produção.

## Decisão

Usar **PostgreSQL** como banco principal (dev e produção).

- Desenvolvimento local: instância PostgreSQL em `127.0.0.1:5432`, banco `barber_manager`
  (banco de testes: `barber_manager_test`).
- Valores monetários em `DECIMAL` (nunca `FLOAT`).
- Testes críticos de banco e **concorrência** rodam em PostgreSQL (ver `phpunit.xml`), **não apenas
  SQLite**.
- Prevenção de conflitos/race conditions via transações e locks suportados pelo PostgreSQL.

## Consequências

- **Positivas:** recursos avançados de integridade e concorrência (constraints, `RETURNING`,
  locking robusto, tipos ricos); comportamento de produção fiel aos testes.
- **Negativas / atenção:**
  - A hospedagem compartilhada **Hostinger Premium não oferece PostgreSQL** — o provedor de produção
    precisa ser redefinido (ex.: VPS ou provedor com PostgreSQL gerenciado). Redefinido no
    [ADR-006](ADR-006-hosting.md): VPS no Brasil com Coolify e PostgreSQL 17 em contêiner.
  - Evitar SQL específico de MySQL (ex.: `after()`, `enum`, `whereRaw` com sintaxe própria) para
    manter portabilidade e clareza.
  - Ambiente de testes exige uma instância PostgreSQL (evitar depender só de SQLite).
