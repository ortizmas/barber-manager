# TASK-093 — Cadastro self-service de empresa com período de teste

## Status

PENDING

## Objetivo

Permitir que uma barbearia crie a própria conta com trial, sem depender do Master.

## Dependências

TASK-021 (`OnboardTenant`), TASK-062 (trial) e TASK-092.

## Escopo

- Página pública de cadastro com dados da empresa, CNPJ e proprietário.
- Reutilizar `OnboardTenant` e o trial configurado.
- Verificação do e-mail do proprietário antes do primeiro acesso.
- Chave de configuração para ligar ou desligar o cadastro público.

## Fora do escopo

Cobrança no cadastro (o trial vem primeiro) e escolha de plano pago no ato.

## Regras de negócio

CNPJ válido e único. Slug gerado pelas regras existentes. A empresa nasce em trial com o plano padrão.

## Segurança e autorização

Rate limiting e CSRF no envio, validação no backend, sem enumeração de e-mails ou CNPJs já cadastrados nas mensagens de erro.

## Arquivos relevantes

- `app/Actions/Tenants/OnboardTenant.php`
- `app/Services/Subscriptions/TenantTrial.php`
- `routes/web.php`

## Critérios de aceitação

- Uma empresa nova consegue se cadastrar, confirmar o e-mail e entrar no painel em trial.
- Com a chave desligada, a rota responde 404.

## Testes obrigatórios

Cadastro válido, CNPJ inválido e repetido, limite de tentativas, e-mail não verificado e isolamento da nova empresa.

## Origem

Revisão de escopo de 2026-12-08.
