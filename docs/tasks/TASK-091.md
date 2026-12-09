# TASK-091 — Rastreamento de erros em produção

## Status

PENDING

## Objetivo

Capturar exceções e lentidão em produção antes do primeiro cliente.

## Dependências

TASK-087.

## Escopo

- Escolher o serviço (Laravel Nightwatch, Sentry ou equivalente) e registrar a escolha.
- Configurar o envio apenas em produção, com tenant e usuário como contexto por ID.
- Revisar que a redação de logs do APPSEC também vale para o serviço.

## Fora do escopo

Painéis de métricas de negócio.

## Regras de negócio

Instalar dependência só com justificativa registrada. Serviço pago exige autorização do usuário.

## Segurança e autorização

Não enviar nomes, telefones, e-mails, tokens ou corpo de requisições. Contexto apenas por IDs.

## Arquivos relevantes

- `bootstrap/app.php`
- `config/logging.php`
- `.env.example`
- `docs/INFRASTRUCTURE.md`

## Critérios de aceitação

- Uma exceção de teste em ambiente publicado aparece no serviço com tenant e usuário por ID.
- Nenhum dado pessoal aparece no evento enviado.

## Testes obrigatórios

Teste automatizado do filtro de dados sensíveis e validação manual no ambiente publicado.

## Origem

Revisão de escopo de 2026-12-08.
