# TASK-087 — Hospedagem de produção compatível com PostgreSQL

## Status

COMPLETED — ADR-006 (VPS da Hostinger no Brasil com Coolify e Docker) aceito pelo usuário em 2026-12-09.

## Objetivo

Escolher o provedor de produção que atende PostgreSQL 17, Cron e PHP 8.5, e registrar a decisão em ADR.

## Dependências

ADR-004, ADR-005 e restrições de infraestrutura do AGENTS.md. Bloqueia a TASK-080 a TASK-083.

## Escopo

- Comparar pelo menos duas opções (VPS administrada pelo projeto e PaaS com PostgreSQL gerenciado) quanto a custo mensal, PostgreSQL 17, Cron, PHP 8.5 e extensões, backups, TLS e acesso SSH.
- Registrar a escolha em `docs/decisions/ADR-006-hosting.md`.
- Atualizar ADR-004, `INFRASTRUCTURE.md` e `PROJECT_OVERVIEW.md`, e renomear o guia de deploy conforme o provedor escolhido.
- Ajustar o título e o escopo da TASK-080 ao novo provedor.

## Fora do escopo

Contratação do serviço, deploy e migração de dados (TASK-080 e TASK-081).

## Regras de negócio

A decisão respeita o AGENTS.md: sem Redis ou workers permanentes obrigatórios. Em 2026-12-09 o usuário pediu Docker em produção para rodar outros projetos na mesma VPS, e o ADR-006 registra essa mudança nas restrições. Não inventar recursos de provedores; cada capacidade citada precisa de fonte oficial no ADR.

## Segurança e autorização

O ADR registra onde ficam backups, a região dos dados (LGPD) e como credenciais são guardadas. Contratar serviço exige autorização do usuário.

## Arquivos relevantes

- `docs/decisions/ADR-004-deployment.md`
- `docs/decisions/ADR-005-postgresql.md`
- `docs/INFRASTRUCTURE.md`
- `docs/DEPLOY_VPS_COOLIFY.md` (antes `DEPLOY_HOSTINGER.md`)
- `docs/PROJECT_OVERVIEW.md`

## Critérios de aceitação

- ADR-006 aprovado pelo usuário, com fontes oficiais de cada requisito.
- Nenhum documento cita a Hostinger Premium como produção.
- TASK-080 descreve a configuração do provedor escolhido.

## Testes obrigatórios

Sem testes automatizados. Conferir as capacidades do provedor na documentação oficial.

## Origem

Revisão de escopo de 2026-12-08.
