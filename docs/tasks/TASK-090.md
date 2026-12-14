# TASK-090 — Monitoramento do Cron e da fila

## Status

COMPLETED — publicado na `main` (`9d431e0`) e conferido em produção em 2026-12-13.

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

## Resultado

### O que foi feito

- `App\Support\Monitoring\SchedulerHeartbeat`: grava no cache (chave global `platform:scheduler-heartbeat`, sem tenant) o horário da última execução do agendador e diz se ela passou de 5 minutos.
- `routes/console.php`: tarefa `scheduler:heartbeat` todo minuto e `queue:prune-failed --hours=<retenção>` diária, às 00:00.
- `config/queue.php`: `queue.failed.retention_hours`, lida de `QUEUE_FAILED_RETENTION_HOURS` (padrão 168 horas, 7 dias). Variável adicionada ao `.env.example` e ao `.env.docker.example`.
- `App\Filament\Widgets\PlatformHealthOverview`: bloco **Saúde da plataforma** na visão geral do Painel Master, com o estado do agendador (Funcionando / Parado) e a contagem de jobs com falha. `canView()` exige Master. A consulta é um `COUNT(*)`: payload e exceção dos jobs nunca são lidos. Atualiza a cada 60 s.
- Documentação: seções 3.7 e 3.8 do `docs/DEPLOY_COOLIFY.md` e seção 7 do `docs/DEPLOY_VPS_COOLIFY.md`.

### Testes

`tests/Feature/Filament/PlatformHealthTest.php`: heartbeat antigo (6 min) mostra o alerta, heartbeat recente (4 min) não mostra, ausência de heartbeat mostra o alerta, contagem de jobs falhos sem e-mail nem exceção do payload na tela, widget visível só para o Master (Proprietário recebe 403 em `/admin` e `canView()` falso), e agenda com o heartbeat todo minuto e o `queue:prune-failed --hours=168` diário.

### Validação local

- `./vendor/bin/pint --test`: aprovado.
- `php artisan test`: 394 testes, 2884 asserções, todos aprovados.
- `php artisan schedule:list`: mostra `scheduler:heartbeat` (`* * * * *`) e `queue:prune-failed --hours=168` (`0 0 * * *`).

### Validação em produção

- [x] Deploy na `main` concluído.
- [x] `php artisan schedule:list` no Terminal da aplicação mostra as duas tarefas novas.
- [x] Depois de 1 ou 2 minutos, o Painel Master mostra **Agendador (Cron): Funcionando**.
- [ ] (Opcional, não relatado) Com a Scheduled Task `scheduler` desativada por mais de 5 minutos, o painel mostra **Parado**. Reativar em seguida.
- [ ] (Opcional, não relatado) **Jobs com falha** mostra o mesmo número que `php artisan queue:failed`.
