# TASK-089 — Integração contínua no GitHub

## Status

COMPLETED — workflow aprovado no GitHub em 2026-12-13, na branch `ci/task-089` e na `main`.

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

## Resultado

### O que foi feito

- `.github/workflows/ci.yml`: um job (`Pint, testes e build`) em `ubuntu-24.04`, disparado em push em qualquer branch, em pull requests e manualmente (`workflow_dispatch`).
- Serviço `postgres:17` com usuário, senha e banco apenas de teste (`barber_manager_test`, o mesmo nome do `phpunit.xml`).
- Ordem dos passos: `composer install`, `./vendor/bin/pint --test`, `npm ci && npm run build`, cópia do `.env.example` com `php artisan key:generate`, `php artisan test`. Qualquer passo que falhe marca o commit como falho.
- PHP 8.5 com as extensões do `Dockerfile` (`pdo_pgsql`, `pgsql`, `intl`, `bcmath`, `gd`, `zip`, `exif`). Node pela versão do `.nvmrc` (22).
- Cache do Composer (`actions/cache`, chave pelo `composer.lock`) e do npm (`actions/setup-node` com `cache: npm`).
- Segurança: `permissions: contents: read`, `persist-credentials: false` no checkout e ações de terceiros fixadas pelo SHA do commit, com a versão em comentário (checkout v7.0.1, setup-php 2.40.0, cache v6.1.0, setup-node v7.2.0). Nenhum segredo.
- As variáveis `DB_*` do job têm prioridade sobre o `.env` e o `phpunit.xml`, que não usa `force`.
- `config/database.php`: removida uma linha em branco duplicada que fazia o `pint --test` falhar na `main`.

### Validação local

- `./vendor/bin/pint --test`: aprovado.
- `npm run build`: aprovado.
- Simulação do CI: PostgreSQL 17 limpo em Docker e as mesmas variáveis `DB_*` do workflow. `php artisan test`: 388 testes, 2860 asserções, todos aprovados, em cerca de 102 s.

### Validação no GitHub

- Branch `ci/task-089`: [execução 49147439848](https://github.com/ortizmas/barber-manager/actions/runs/49147439848), aprovada em cerca de 2 min.
- `main` (commit `2e9817a`): [execução 49147814464](https://github.com/ortizmas/barber-manager/actions/runs/49147814464), aprovada.
