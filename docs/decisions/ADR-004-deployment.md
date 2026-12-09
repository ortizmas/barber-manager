# ADR-004 — Deploy em hospedagem compartilhada (Hostinger Premium)

- **Status:** Substituído quanto ao provedor pelo [ADR-006](ADR-006-hosting.md)
- **Data:** 2026-11-29

> **Provedor substituído:** a Hostinger Premium (hospedagem compartilhada) oferece apenas
> MySQL/MariaDB e não atende ao PostgreSQL ([ADR-005](ADR-005-postgresql.md)). O provedor de produção
> passou a ser uma VPS no Brasil com Coolify ([ADR-006](ADR-006-hosting.md)). Os
> princípios de deploy abaixo continuam valendo: filas, cache e sessões em `database`, Cron
> periódico, assets compilados e nenhuma dependência obrigatória de Redis ou workers permanentes.
> O ADR-006 passou a usar Docker como formato de entrega em produção. A estrutura `laravel/` + `public_html/` deixa de se aplicar.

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
