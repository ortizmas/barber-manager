# TASK-105 — Remover sobras do esqueleto Laravel

## Status

PENDING

## Objetivo

Tirar do projeto arquivos de exemplo que não testam nem fazem nada do produto.

## Dependências

TASK-092 (remove `welcome.blade.php`).

## Escopo

- Remover `tests/Feature/ExampleTest.php` e `tests/Unit/ExampleTest.php`.
- Remover o comando `inspire` de `routes/console.php`.

## Fora do escopo

Outras limpezas.

## Regras de negócio

Conferir antes que nada depende desses arquivos.

## Segurança e autorização

Sem impacto.

## Arquivos relevantes

- `tests/Feature/ExampleTest.php`
- `tests/Unit/ExampleTest.php`
- `routes/console.php`

## Critérios de aceitação

- A suíte passa sem os arquivos.

## Testes obrigatórios

Suíte completa.

## Origem

Revisão de escopo de 2026-12-08.
