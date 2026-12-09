# TASK-090 — Monitoramento do Cron e da fila

## Status

PENDING

## Objetivo

Avisar quando o agendador parar ou quando jobs falharem, já que lembretes e e-mails dependem do Cron.

## Dependências

TASK-070, TASK-086 e TASK-087.

## Escopo

- Registrar a última execução do `schedule:run` (heartbeat) e exibir alerta no Painel Master quando passar de 5 minutos sem execução.
- Exibir a contagem de `failed_jobs` no Painel Master.
- Agendar `queue:prune-failed` com retenção configurável.
- Documentar as linhas de Cron no guia de deploy.

## Fora do escopo

Notificação externa (e-mail ou chat) do alerta, que pode usar a TASK-091.

## Regras de negócio

O heartbeat é global da plataforma, não por empresa. O alerta aparece só para o Master.

## Segurança e autorização

A contagem de jobs falhos não expõe o payload dos jobs, que pode conter dados pessoais.

## Arquivos relevantes

- `routes/console.php`
- `app/Filament/Widgets/`
- `docs/DEPLOY_VPS_COOLIFY.md`

## Critérios de aceitação

- Com o Cron parado por mais de 5 minutos, o Painel Master mostra o alerta.
- Jobs falhos aparecem em contagem no Painel Master.
- `queue:prune-failed` está na agenda do Laravel.

## Testes obrigatórios

Testar o alerta com heartbeat antigo e recente, a visibilidade só para Master e a ausência de payload na tela.

## Origem

Revisão de escopo de 2026-12-08.
