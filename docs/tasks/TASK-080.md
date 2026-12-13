# TASK-080 — Configuração da VPS de produção com Coolify

## Status

IN_PROGRESS

## Objetivo

Preparar o servidor de produção definido no [ADR-006](../decisions/ADR-006-hosting.md): VPS KVM 2 da
Hostinger no data center do Brasil, com Ubuntu 24.04 e Coolify, a aplicação em contêiner Docker com
PHP 8.5, PostgreSQL 17, Cron, TLS e backups.

## Dependências

TASK-087 e ADR-006 aprovado. Antecede a TASK-081 (deploy).

## Escopo

- Instalar o Coolify pelo script oficial, criar a conta de administrador logo em seguida, guardar
  `/data/coolify/source/.env` fora do servidor e ativar 2FA.
- Colocar o painel atrás de domínio com HTTPS e fechar a porta 8000.
- Endurecer o acesso: SSH só por chave, 2FA na Hostinger, firewall com 22, 80 e 443.
- Criar o `Dockerfile` e o `.dockerignore` do projeto, a partir de `php:8.5-fpm`, com Nginx, as
  extensões exigidas, build em estágios e processo sem root, conforme o
  [guia](../DEPLOY_VPS_COOLIFY.md). Validar a imagem localmente antes de publicar.
- Criar o PostgreSQL 17 no Coolify, sem porta pública, com roles separadas de migração e execução.
- Criar a aplicação a partir do GitHub com build por Dockerfile, variáveis no Coolify, volume
  persistente de `storage/` e comando pós-deploy.
- Configurar a Scheduled Task com `schedule:run` a cada minuto.
- Configurar o domínio com TLS e a redação de links sensíveis.
- Configurar o backup diário do PostgreSQL com cópia S3 no Brasil, definir retenção e testar a
  restauração em banco isolado.
- Configurar SMTP.
- Conferir `composer check-platform-reqs` e `php artisan security:check-production` no contêiner.

## Fora do escopo

Migração de dados e abertura pública (TASK-081 e TASK-082). Configuração dos outros projetos da VPS.

## Regras de negócio

Nenhuma alteração de código de negócio. O desenvolvimento local e os testes continuam sem exigir
Docker. A aplicação não pode passar a exigir Redis ou workers permanentes.

## Segurança e autorização

Contratar serviços e usar credenciais reais exige autorização do usuário. Variáveis de produção ficam
só no Coolify, nunca na imagem nem no repositório. Dados e backups ficam no Brasil. O banco do Barber
Manager não é compartilhado com outros projetos.

## Arquivos relevantes

- `docs/decisions/ADR-006-hosting.md`
- `docs/DEPLOY_VPS_COOLIFY.md`
- `docs/INFRASTRUCTURE.md`
- `docs/BACKUP_RESTORE.md`
- `Dockerfile` e `.dockerignore` (novos)

## Critérios de aceitação

- Checklist da seção 10 do guia de deploy cumprido e registrado em `INFRASTRUCTURE.md`.
- Imagem construída localmente e no Coolify, com PHP 8.5 e as extensões exigidas.
- Restauração de backup testada em banco isolado.
- `security:check-production` sem pendências.

## Testes obrigatórios

Build da imagem e conferências manuais no servidor, registradas com data e resultado real. A suíte
PHPUnit continua passando fora do Docker.

## Andamento

- 2026-12-09 — `Dockerfile`, `.dockerignore` e a pasta `docker/` criados e validados localmente com
  `compose.yaml` (app, PostgreSQL 17, agendador e fila). Resultados em
  [DOCKER_LOCAL.md](../DOCKER_LOCAL.md#10-registro-da-validação). Falta a parte do servidor.
- 2026-12-09 a 2026-12-13 — Servidor publicado: Coolify em `https://coolify.flexcodlabs.cloud`
  (porta 8000 fechada no firewall da Hostinger, só 22, 80 e 443 abertas), aplicação em
  `https://agenda.flexcodlabs.cloud` com TLS, PostgreSQL 17 sem porta pública, roles
  `barber_migrator`/`barber_app` separadas, pós-deploy com `--database=pgsql_migrator`, Scheduled
  Tasks de agendador e fila e backup diário local do `barber-db`. `security:check-production` com
  as cinco verificações OK em 2026-12-13. Passo a passo e problemas resolvidos em
  [DEPLOY_COOLIFY.md](../DEPLOY_COOLIFY.md).
- 2026-12-13 — Volume persistente `barber-storage` montado em `/var/www/html/storage`, com dono
  `www-data`. Arquivo de teste preservado após Redeploy.

### Pendências para concluir

- Cópia externa dos backups (S3 no Brasil), retenção definida e teste de restauração em banco
  isolado.
- SMTP (`MAIL_MAILER` ainda é `log`).
- Endurecimento: SSH só por chave, 2FA na Hostinger e no Coolify, cópia de
  `/data/coolify/source/.env` fora do servidor.
- Redação de links sensíveis nos logs do proxy.
- `composer check-platform-reqs` registrado no contêiner do servidor.
- Confirmar as URLs do GitHub App no domínio do painel (deploy automático no push).

## Origem

Roadmap, FASE 10. Ajustada ao novo provedor pela TASK-087 em 2026-12-08 e ao Coolify em 2026-12-09.
