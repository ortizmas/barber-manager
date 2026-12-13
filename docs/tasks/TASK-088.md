# TASK-088 — Suíte de testes completa sem estouro de memória

## Status

COMPLETED — validado no PostgreSQL local em 2026-12-13.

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

## Resultado

### Causa

- **Vazamento real (corrigido):** o Livewire guarda o redirecionador e os models resolvidos em propriedades estáticas (`SupportRedirects::$redirectorCacheStack` e `SupportModels::$resolvedModels`) e só as limpa dentro de `Livewire::test()`. Os testes de painel usam requisições HTTP reais, então essas listas cresciam a cada teste e mantinham vivo o container inteiro do teste anterior. Repetindo a mesma classe de teste Filament 12 vezes, a memória subia cerca de 0,6 MB por classe; depois da correção, cerca de 0,02 MB.
- **Código compilado (não é vazamento):** o PHP do Herd roda o CLI com `opcache.enable_cli=Off`. Sem OPcache, o código compilado de todas as classes carregadas (Filament, Livewire, Laravel) fica no heap e conta para o `memory_limit`. Só esse custo passa de 100 MB e não volta a cair, porque as classes continuam carregadas até o fim do processo.

### Correção

- `tests/TestCase.php`: `tearDown()` chama `Livewire::flushState()` antes de destruir a aplicação.
- `phpunit.xml`: `<ini name="memory_limit" value="256M"/>`, com folga de cerca de 1,8x sobre o pico medido. Vale para `php artisan test` e `composer test`.

### Pico de memória medido (`memory_get_peak_usage`, suíte completa)

| Cenário | Antes | Depois |
|---|---|---|
| CLI padrão (OPcache desligado) | 148,7 MB | 139,0 MB |
| OPcache ligado no CLI (mostra só os dados) | 53,7 MB | 43,8 MB |
| Memória retida no fim da suíte, OPcache ligado | 46 MB no bloco Filament | 36,8 MB |

Antes da correção, `php artisan test` com 128 MB parava por falta de memória.

### Suíte completa

`php artisan test` com o PHP local em 128 MB (o `phpunit.xml` sobe para 256 MB): 388 testes, 2860 asserções, todos aprovados, em cerca de 113 s no PostgreSQL local.
