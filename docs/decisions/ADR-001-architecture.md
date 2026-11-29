# ADR-001 — Arquitetura: monólito modular multi-tenant

- **Status:** Aceito
- **Data:** 2026-11-29

## Contexto

A plataforma atenderá diversas barbearias (tenants) com o mesmo produto, hospedada inicialmente em
**hospedagem compartilhada (Hostinger Premium)**, sem Docker/Redis/workers permanentes.

## Decisão

Adotar **monólito modular multi-tenant**: uma única aplicação Laravel, um único banco de dados,
múltiplas empresas independentes isoladas por `tenant_id`, com regras de negócio separadas por
domínio (`app/Domain/*`) e administração global separada da operação por empresa.

Não usar microsserviços nem banco por tenant nesta fase.

## Consequências

- **Positivas:** simplicidade operacional, compatível com hospedagem compartilhada, um único deploy,
  transações consistentes entre módulos.
- **Negativas:** escopo de dados compartilhado exige disciplina rigorosa de isolamento e testes.
- Migração futura para VPS/Redis/S3/workers deve ser possível sem reescrever regras de negócio.
