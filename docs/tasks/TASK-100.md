# TASK-100 — Modo estrito do Eloquent fora de produção

## Status

PENDING

## Objetivo

Detectar consultas N+1 e atributos descartados durante o desenvolvimento e os testes.

## Dependências

TASK-088.

## Escopo

- Chamar `Model::shouldBeStrict(! app()->isProduction())` no `AppServiceProvider`.
- Corrigir os carregamentos preguiçosos que a suíte revelar.

## Fora do escopo

Otimizações que não aparecerem como erro do modo estrito.

## Regras de negócio

Produção não muda de comportamento.

## Segurança e autorização

Sem impacto em autorização.

## Arquivos relevantes

- `app/Providers/AppServiceProvider.php`

## Critérios de aceitação

- A suíte passa com o modo estrito ligado.

## Testes obrigatórios

Suíte completa.

## Origem

Revisão de escopo de 2026-12-08.
