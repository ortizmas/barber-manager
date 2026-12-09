# TASK-099 — Área do cliente

## Status

PENDING

## Objetivo

Dar ao cliente acesso a histórico, próximos horários, saldo de fidelidade e clube de assinatura.

## Dependências

TASK-039, TASK-056, TASK-058 e TASK-094.

## Escopo

- Acesso por link mágico enviado ao e-mail ou telefone cadastrado, sem senha.
- Telas de próximos agendamentos, histórico, pontos e clube.
- Perfil Cliente previsto no PROJECT_OVERVIEW.

## Fora do escopo

Aplicativo móvel e pagamento online pelo cliente.

## Regras de negócio

O cliente vê apenas seus próprios dados naquela empresa.

## Segurança e autorização

Links mágicos de uso único com expiração curta, rate limiting e sem revelar se o contato existe.

## Arquivos relevantes

- `app/Models/Customer.php`
- `routes/web.php`
- `resources/views/booking/`

## Critérios de aceitação

- O cliente entra pelo link e vê apenas seus dados.
- Um link usado ou vencido não dá acesso.

## Testes obrigatórios

Link válido, vencido e reutilizado, cliente de outra empresa e IDs manipulados.

## Origem

Revisão de escopo de 2026-12-08.
