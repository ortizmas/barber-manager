# TASK-098 — Lembretes automáticos por WhatsApp

## Status

PENDING

## Objetivo

Enviar lembretes pelo WhatsApp sem ação manual da recepção.

## Dependências

TASK-069, TASK-070 e TASK-091.

## Escopo

- Estudo da API oficial do WhatsApp Business (custos, modelos aprovados e requisitos), registrado em ADR.
- Credenciais por empresa, criptografadas.
- Envio pela fila respeitando a autorização de contato do cliente.
- Módulo controlado por plano.

## Fora do escopo

Conversa bidirecional e chatbot.

## Regras de negócio

Só envia para clientes com autorização de WhatsApp. Um lembrete por agendamento. Falhas não bloqueiam o e-mail.

## Segurança e autorização

Credenciais criptografadas, contexto de tenant restaurado no job e nenhum telefone em logs. Mensagens reais exigem autorização do usuário.

## Arquivos relevantes

- `app/Support/WhatsApp/ClickToChat.php`
- `app/Jobs/SendAppointmentReminder.php`
- `app/Services/Subscriptions/PlanAccess.php`

## Critérios de aceitação

- Com o módulo ativo e a autorização dada, o cliente recebe o lembrete no horário configurado.
- Sem autorização ou sem módulo, nada é enviado.

## Testes obrigatórios

Envio simulado com cliente HTTP falso, autorização, módulo do plano, idempotência e isolamento.

## Origem

Revisão de escopo de 2026-12-08.
