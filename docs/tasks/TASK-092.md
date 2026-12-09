# TASK-092 — Página inicial do produto

## Status

PENDING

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
