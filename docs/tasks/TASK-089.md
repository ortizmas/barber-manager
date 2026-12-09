# TASK-089 — Integração contínua no GitHub

## Status

PENDING

## Objetivo

Validar estilo, testes e build a cada push e pull request.

## Dependências

TASK-088.

## Escopo

- Criar `.github/workflows/ci.yml` com serviço PostgreSQL 17, PHP 8.5 e Node 22.
- Executar `composer install`, `./vendor/bin/pint --test`, `php artisan test` e `npm ci && npm run build`.
- Usar cache do Composer e do npm.

## Fora do escopo

Deploy automático e análise estática (pode virar tarefa futura).

## Regras de negócio

O CI usa apenas variáveis de teste. Nenhum segredo real no workflow.

## Segurança e autorização

Permissões mínimas no workflow (`contents: read`). Ações de terceiros fixadas por versão.

## Arquivos relevantes

- `.github/workflows/ci.yml`
- `phpunit.xml`
- `.env.example`

## Critérios de aceitação

- O workflow passa na branch principal.
- Uma falha de Pint, teste ou build marca o commit como falho.

## Testes obrigatórios

Rodar o workflow em uma branch e conferir o resultado no GitHub.

## Origem

Revisão de escopo de 2026-12-08.
