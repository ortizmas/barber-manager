# ADR-004 — Deploy em hospedagem compartilhada (Hostinger Premium)

- **Status:** Em revisão (parcialmente substituído por [ADR-005](ADR-005-postgresql.md))
- **Data:** 2026-11-29

> **Em revisão:** com a adoção de **PostgreSQL** (ADR-005), o provedor **Hostinger Premium**
> (hospedagem compartilhada, que oferece apenas MySQL/MariaDB) **não atende** ao banco de produção.
> Os princípios de deploy abaixo seguem válidos, mas o **provedor de produção precisa ser
> redefinido** (ex.: VPS ou provedor com PostgreSQL gerenciado). Ver `docs/INFRASTRUCTURE.md`.

## Contexto

O produto será hospedado inicialmente em **hospedagem compartilhada** (Hostinger Premium), com
limitações de ambiente (sem root, sem serviços permanentes, Cron periódico, assets estáticos).

## Decisão

Projetar para as restrições da hospedagem compartilhada:

- Filas com driver `database`, processadas por **Cron** (`queue:work --stop-when-empty`).
- Cache e sessões em `database`.
- Assets compilados com Vite **antes** do deploy; produção recebe apenas os arquivos compilados.
- Estrutura `laravel/` + `public_html/` (document root preferencialmente em `public/`).
- Nenhuma dependência obrigatória de Docker/Redis/Octane/Horizon/WebSockets próprios em produção.

## Consequências

- **Positivas:** compatível com o plano contratado; custo baixo; deploy simples.
- **Negativas:** limita processamento assíncrono e concorrência; exige otimização de consultas e
  processamento em lotes. **Pendências de infraestrutura precisam ser confirmadas** antes do go-live
  (PHP, extensões, PostgreSQL, SSH, Cron, document root) — ver `docs/INFRASTRUCTURE.md`.
