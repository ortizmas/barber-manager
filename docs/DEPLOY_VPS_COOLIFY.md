# DEPLOY — VPS no Brasil com Coolify

Provedor definido no [ADR-006](decisions/ADR-006-hosting.md): VPS KVM 2 da Hostinger no data
center do Brasil, com Ubuntu 24.04 e o Coolify instalado pelo script oficial. O Barber Manager roda em contêineres
gerenciados pelo Coolify, ao lado de outros projetos. A configuração inicial é feita na
[TASK-080](tasks/TASK-080.md). Contratar serviços exige autorização do responsável pelo produto.

> O passo a passo aplicado em produção, com os problemas encontrados e as soluções (healthcheck,
> proxy HTTPS, usuários `barber_migrator`/`barber_app`, backup e Scheduled Tasks), está em
> [DEPLOY_COOLIFY.md](DEPLOY_COOLIFY.md).

## 1. Servidor e instalação do Coolify

Referência: [instalação do Coolify](https://coolify.io/docs/start-with-self-hosted).

1. Criar a VPS com **Ubuntu 24.04 LTS limpo**, no data center do Brasil. Não marcar Docker Manager
   nem outro painel: o instalador do Coolify instala o Docker.
2. Entrar por SSH como root (ou `sudo -i`) e rodar o instalador oficial:

```bash
curl -fsSL https://cdn.coollabs.io/coolify/install.sh | bash
```

3. Abrir `http://IP-DO-SERVIDOR:8000` e **criar a conta de administrador logo em seguida**. A
   documentação avisa que quem chegar primeiro à página de cadastro vira administrador e ganha
   acesso root ao servidor. Numa instância sem contas, a janela de cadastro fica aberta por 10
   minutos após a inicialização.
4. Guardar uma cópia de `/data/coolify/source/.env` em local seguro, fora do servidor. Ele tem os
   segredos da instalação e é necessário para restaurar o Coolify.
5. Ativar 2FA no Coolify e na Hostinger.
6. Dar ao painel um domínio próprio com TLS (por exemplo, `https://coolify.dominio.com.br`) e,
   depois disso, **fechar a porta 8000** no firewall. O painel passa a ser acessado só pelo domínio
   com HTTPS.
7. SSH só por chave. Firewall com apenas 22, 80 e 443 abertas. As portas internas do Coolify e dos
   bancos não ficam expostas.
8. Manter o Ubuntu, o Docker e o Coolify atualizados.

## 2. Organização no Coolify

- Um **projeto** do Coolify para o Barber Manager, com o ambiente `production`. Outros sistemas
  ficam em projetos separados, cada um com seus contêineres, banco e variáveis.
- Recursos do Barber Manager:
  1. **PostgreSQL 17** (imagem `postgres:17-alpine`), sem porta pública.
  2. **Aplicação** a partir do GitHub, com build por **Dockerfile**.
  3. **Scheduled Task** do Cron.

## 3. Imagem da aplicação

O Nixpacks do Coolify lista PHP só até 8.4, então o projeto usa o `Dockerfile` próprio da raiz do
repositório, já construído e testado no Mac conforme [DOCKER_LOCAL.md](DOCKER_LOCAL.md). No Coolify,
escolher o build pack **Dockerfile** (não Docker Compose: o `compose.yaml` é só local) e informar
a porta **8080** em Ports Exposes. Requisitos da imagem:

- Base na imagem oficial `php:8.5-fpm` (ou `php:8.5-fpm-alpine`), com Nginx servindo `public/`.
- Extensões: `pdo_pgsql`, `intl`, `mbstring`, `bcmath`, `gd`, `zip` e `opcache`.
- Build em estágios: `composer install --no-dev --optimize-autoloader` e `npm ci && npm run build`
  (Node 22) nos estágios de build. O estágio final não leva Node, `.env`, `node_modules` nem testes.
- `.dockerignore` excluindo `.env`, `.git`, `node_modules`, `vendor`, `storage/logs/*` e `tests/`.
- Processo rodando sem root dentro do contêiner, com escrita só em `storage/` e `bootstrap/cache/`.
- Porta exposta configurada em **Ports Exposes** no Coolify.
- Conferir dentro do contêiner:

```bash
php -v
php -m | grep -E 'pdo_pgsql|intl|mbstring|bcmath|gd|zip'
composer check-platform-reqs --no-dev
```

## 4. Variáveis de produção (referência)

As variáveis ficam só no Coolify, nunca na imagem nem no repositório.

```dotenv
APP_NAME="Barber Manager"
APP_ENV=production
APP_DEBUG=false
APP_KEY=
APP_URL=https://dominio.com.br
APP_LOCALE=pt_BR
APP_FALLBACK_LOCALE=pt_BR

DB_CONNECTION=pgsql
DB_HOST=            # nome interno do banco no Coolify
DB_PORT=5432
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true

CACHE_STORE=database
QUEUE_CONNECTION=database

FILESYSTEM_DISK=local

LOG_CHANNEL=daily
LOG_LEVEL=warning

SENTRY_LARAVEL_DSN=          # chave do projeto no Sentry (TASK-091)
SENTRY_ENVIRONMENT=production
SENTRY_TRACES_SAMPLE_RATE=0.1   # 10% das requisições medidas para lentidão
```

- `SENTRY_LARAVEL_DSN`: copiar de *Project Settings → Client Keys (DSN)* no Sentry. Sem ele, nada é
  enviado. Ver [INFRASTRUCTURE.md](INFRASTRUCTURE.md#rastreamento-de-erros-task-091).

- `APP_KEY`: gerar **uma única vez** por ambiente. Nunca regenerar em produção sem avaliar impacto.
- Usar roles separadas de migração e de execução no PostgreSQL, conforme
  [INFRASTRUCTURE.md](INFRASTRUCTURE.md).

## 5. Armazenamento persistente

Montar um volume persistente em `/var/www/html/storage` (ou o caminho usado no Dockerfile). Sem
isso, uploads, arquivos privados por empresa e logs somem a cada deploy. Criar o link público com
`php artisan storage:link` no deploy.

## 6. Deploy

- Conectar o repositório pelo **GitHub App** do Coolify, branch `main`, com deploy a cada push.
- Comando pós-deploy (Post-deployment command) no contêiner da aplicação:

```bash
php artisan migrate --force && php artisan optimize && php artisan filament:optimize && php artisan storage:link
```

- Antes de migrations que alteram dados, exigir backup e revisão das alterações.

## 7. Cron e fila

Scheduled Task do Coolify no contêiner da aplicação, a cada minuto (`* * * * *`):

```bash
php artisan schedule:run
```

A fila usa o driver `database` e é processada pelo agendador com `--stop-when-empty`, sem worker
permanente:

```bash
php artisan queue:work database --stop-when-empty --max-time=50 --timeout=40 --tries=3
```

- Manter `retry_after` maior que o `timeout`.
- Usar `withoutOverlapping`/locks para evitar execuções simultâneas indevidas.
- O horário das tarefas segue o fuso do servidor. A aplicação continua gravando em UTC.

Tarefas da agenda do Laravel (`routes/console.php`, conferir com `php artisan schedule:list`):

| Tarefa | Frequência |
|---|---|
| `appointments:expire-reservations` | todo minuto |
| `appointments:queue-reminders` | a cada 5 minutos |
| `scheduler:heartbeat` | todo minuto |
| `queue:prune-failed --hours=$QUEUE_FAILED_RETENTION_HOURS` (padrão 168) | diário, 00:00 |

O `scheduler:heartbeat` alimenta o bloco **Saúde da plataforma** do Painel Master, que avisa
quando o Cron fica mais de 5 minutos sem rodar e mostra a contagem de jobs com falha
([TASK-090](tasks/TASK-090.md)). Detalhes em [DEPLOY_COOLIFY.md](DEPLOY_COOLIFY.md#38-monitoramento-do-agendador-e-da-fila).

## 8. TLS e domínio

Informar o domínio com `https://` na aplicação. O proxy do Coolify (Traefik ou Caddy) emite e renova
o certificado. As portas 80 e 443 precisam estar abertas. Aplicar a redação de links sensíveis
descrita em [INFRASTRUCTURE.md](INFRASTRUCTURE.md) no servidor web do contêiner e no proxy.

## 9. Backups

- Backup agendado do PostgreSQL no Coolify (`pg_dump --format=custom`), diário, com retenção
  definida e cópia em armazenamento S3 compatível com região no Brasil.
- Backup semanal da VPS pela Hostinger.
- Cópia do volume de `storage/`, conforme [BACKUP_RESTORE.md](BACKUP_RESTORE.md).
- Testar a restauração em banco isolado antes do go-live. Um backup concluído só prova que o
  arquivo foi criado.

## 10. Checklist antes do go-live

- [ ] Domínio e TLS da aplicação e do painel do Coolify, com a porta 8000 fechada.
- [ ] Cópia de `/data/coolify/source/.env` guardada fora do servidor.
- [ ] 2FA no Coolify e na Hostinger, SSH por chave e firewall.
- [ ] Imagem com PHP 8.5, extensões e `composer check-platform-reqs`.
- [ ] PostgreSQL 17 sem porta pública e roles separadas.
- [ ] Volume persistente de `storage/`.
- [ ] Scheduled Task a cada minuto, conferida pelos logs.
- [ ] E-mail (SMTP).
- [ ] Backups, retenção, cópia externa e restauração testada.
- [ ] `php artisan security:check-production` sem pendências.
- [ ] Procedimento de atualização e rollback (redeploy da imagem anterior).

> Não executar comandos destrutivos em produção sem autorização.
