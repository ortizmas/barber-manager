# TASK-092 — Página inicial do produto

## Status

COMPLETED

## Objetivo

Substituir a página padrão do Laravel na rota `/`.

## Dependências

Design system (`UI_DESIGN_SYSTEM.md`).

## Escopo

- Criar página inicial com nome comercial configurável, proposta, planos ativos e acesso ao login.
- Remover `welcome.blade.php` e qualquer link para laravel.com.

## Fora do escopo

Cadastro self-service (TASK-093), blog e SEO avançado.

## Regras de negócio

Os planos exibidos vêm do cadastro de planos ativos. Nome comercial vem de configuração, sem texto fixo.

## Segurança e autorização

Página pública e só de leitura. Não expõe dados de empresas.

## Arquivos relevantes

- `routes/web.php`
- `resources/views/welcome.blade.php`
- `app/Models/Plan.php`

## Critérios de aceitação

- `/` exibe a página do produto, responsiva e em pt-BR.
- Nenhuma referência ao Laravel aparece na página.

## Testes obrigatórios

Teste de rota com planos ativos e inativos.

## Origem

Revisão de escopo de 2026-12-08.

## Decisões técnicas

- O nome comercial vem de `config('app.name')` (`APP_NAME`), a mesma fonte dos painéis. O valor
  padrão em `config/app.php` deixou de ser `Laravel` e passou a ser `Barber Manager`.
- `App\Http\Controllers\HomeController` lista só planos com `is_active`, ordenados por preço, e lê
  apenas as colunas exibidas. A página não consulta empresas.
- Cada plano mostra preço em BRL, periodicidade, descrição, limites (vazio = "Sem limite") e os
  módulos de `PlanFeature`, marcando os bloqueados pelo plano.
- O acesso leva ao login do painel da barbearia (`/painel/login`). O Painel Master não é divulgado.
- `tests/Feature/ExampleTest.php` continua, pois sua remoção é escopo da TASK-105.

## Resultado

`/` exibe a página do produto em `resources/views/home.blade.php`, responsiva e em pt-BR.
`welcome.blade.php` foi removido. Testes em `tests/Feature/Home/HomePageTest.php` cobrem planos
ativos e inativos, estado vazio, nome configurável, link de login, ausência de "Laravel" e de dados
de empresas. Suíte completa: 406 testes, 3005 asserções. Pint e build passaram. Visual conferido em
desktop e em celular de 375 px, sem rolagem horizontal.
