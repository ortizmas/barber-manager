# TASK-088 — Suíte de testes completa sem estouro de memória

## Status

PENDING

## Objetivo

Fazer `php artisan test` rodar inteiro no ambiente local e no CI.

## Dependências

Nenhuma. Pré-requisito da TASK-089.

## Escopo

- Definir `memory_limit` no `phpunit.xml` (`<ini name="memory_limit" value="512M"/>`) ou no script `composer test`.
- Medir o pico de memória por grupo de testes e identificar o que cresce (suspeita: testes Filament e Livewire).
- Corrigir vazamentos encontrados, se a causa for do projeto.

## Fora do escopo

Paralelização com ParaTest e reescrita dos testes existentes.

## Regras de negócio

O limite não pode mascarar vazamento real: registrar o pico medido antes e depois na seção Resultado.

## Segurança e autorização

Sem impacto em autorização.

## Arquivos relevantes

- `phpunit.xml`
- `composer.json`
- `tests/TestCase.php`
- `tests/Feature/Filament/`

## Critérios de aceitação

- `php artisan test` termina sem erro de memória com o PHP local em 128 MB padrão.
- O pico de memória medido está registrado nesta tarefa.

## Testes obrigatórios

Executar a suíte completa no PostgreSQL e registrar número de testes, asserções e tempo.

## Origem

Revisão de escopo de 2026-12-08.
