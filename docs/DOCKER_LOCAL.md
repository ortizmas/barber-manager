# Docker local — rodar a imagem de produção no Mac

Este guia sobe no seu Mac a **mesma imagem** que irá para a VPS com Coolify
([ADR-006](decisions/ADR-006-hosting.md), [TASK-080](tasks/TASK-080.md)). Serve para testar o
`Dockerfile` antes de configurar o servidor.

O Docker é **opcional**. O desenvolvimento do dia a dia (`composer dev`, Postgres local) e os testes
(`php -d memory_limit=1G vendor/bin/phpunit`) continuam sem Docker, do mesmo jeito de antes.

## 1. Conceitos em 1 minuto

| Termo | O que é, neste projeto |
|---|---|
| **Imagem** | Um "pacote" pronto com Linux, PHP 8.5, Nginx, o código e as dependências. É gerada pelo `Dockerfile`. É o que o Coolify vai construir e rodar. |
| **Contêiner** | Uma imagem em execução. A mesma imagem pode rodar em vários contêineres ao mesmo tempo, cada um com um comando diferente. |
| **Volume** | Uma pasta que sobrevive quando o contêiner é recriado. Guarda o banco (`pgdata`) e o `storage/` (`storage`). |
| **Docker Compose** | Um arquivo (`compose.yaml`) que descreve vários contêineres juntos e os sobe com um comando. Usado só no Mac. |
| **Build em estágios** | O `Dockerfile` usa Composer e Node para preparar tudo, mas a imagem final só leva o resultado, sem Node nem Composer. |

## 2. Os arquivos

| Arquivo | Para quê |
|---|---|
| `Dockerfile` | Receita da imagem de produção (reaproveitada no Coolify). |
| `.dockerignore` | O que **não** entra na imagem: `.env`, `.git`, `node_modules`, `vendor`, `tests`, logs. |
| `docker/nginx.conf` | Nginx na porta 8080, sem root, servindo `public/`. |
| `docker/php.ini`, `docker/php-fpm.conf` | Ajustes de PHP, OPcache e do PHP-FPM. |
| `docker/supervisord.conf` | Mantém Nginx e PHP-FPM rodando juntos no contêiner web. |
| `docker/entrypoint.sh` | Roda ao iniciar cada contêiner: cria as pastas de `storage/`, roda migrations (só no Mac) e gera os caches. |
| `docker/queue-worker.sh` | Processa a fila a cada minuto até esvaziar, igual à produção. |
| `compose.yaml` | Só para o Mac: app, PostgreSQL 17, agendador e fila. O Coolify não usa. |
| `.env.docker.example` | Modelo das variáveis do ambiente Docker. A cópia `.env.docker` fica fora do Git. |

## 3. Os quatro contêineres

```
                  http://localhost:8080
                           │
                 ┌─────────▼─────────┐
                 │ app               │  Nginx + PHP-FPM (site e painéis)
                 └─────────┬─────────┘
  ┌───────────────┐        │        ┌───────────────┐
  │ scheduler     │        │        │ queue         │
  │ schedule:work │        │        │ queue:work    │
  └───────┬───────┘        │        └───────┬───────┘
          └────────────────┼────────────────┘
                 ┌─────────▼─────────┐
                 │ db (Postgres 17)  │  porta 5433 no Mac
                 └───────────────────┘
```

`app`, `scheduler` e `queue` usam **a mesma imagem**, só mudando o comando. Os três compartilham o
volume de `storage/`. Em produção, o Coolify faz o papel do `scheduler` com uma Scheduled Task
(`schedule:run` a cada minuto) e a fila é processada sem worker permanente.

## 4. Pré-requisito: Docker Desktop

O Docker Desktop já está instalado neste Mac (versão 29.7). Para conferir:

```bash
docker --version
```

```bash
docker info
```

Se `docker info` reclamar que não conecta, abra o app **Docker** (ícone da baleia) e espere ficar
"Running". Em outro Mac, instale o Docker Desktop pelo site oficial ou use o OrbStack, que é mais
leve e aceita os mesmos comandos.

## 5. Primeira vez

1. Crie o arquivo de variáveis a partir do modelo:

```bash
cp .env.docker.example .env.docker
```

2. Gere uma chave e cole o resultado em `APP_KEY=` dentro de `.env.docker`:

```bash
php artisan key:generate --show
```

3. Construa a imagem e suba tudo em segundo plano (`-d`). A primeira vez demora alguns minutos,
   porque o Docker baixa as imagens base e compila as extensões do PHP:

```bash
docker compose up -d --build
```

4. Veja se está tudo de pé. `app` e `db` devem aparecer como `healthy`:

```bash
docker compose ps
```

5. Crie um usuário Master para entrar no painel (a senha aparece na tela):

```bash
docker compose exec app php artisan barber:master voce@example.com
```

6. Abra <http://localhost:8080/admin> (Master) ou <http://localhost:8080/painel> (barbearia).

As migrations rodam sozinhas toda vez que o contêiner `app` inicia (`RUN_MIGRATIONS=true` no
`compose.yaml`). Em produção isso fica no comando pós-deploy do Coolify.

## 6. Dia a dia

| Quero... | Comando |
|---|---|
| Subir tudo | `docker compose up -d` |
| Ver o estado | `docker compose ps` |
| Ver logs (Ctrl+C sai) | `docker compose logs -f app` (ou `scheduler`, `queue`, `db`) |
| Rodar um comando artisan | `docker compose exec app php artisan about` |
| Abrir um terminal no contêiner | `docker compose exec app bash` |
| Reconstruir depois de mudar o código | `docker compose up -d --build` |
| Parar tudo (dados ficam) | `docker compose down` |
| Apagar também banco e storage do Docker | `docker compose down -v` (cuidado: apaga os volumes) |

O código fica **dentro** da imagem, não espelhado do seu Mac. Mudou um arquivo? Rode
`docker compose up -d --build` para ver a mudança no Docker. Para editar e ver na hora, continue
usando `composer dev`.

O banco do Docker é separado do seu Postgres local. Para abrir com TablePlus ou DBeaver: host
`127.0.0.1`, porta `5433`, usuário, senha e banco do `.env.docker`.

E-mails não são enviados: `MAIL_MAILER=log` grava no log do contêiner (`docker compose logs app`).

## 7. Ensaiar a produção

Para testar como no servidor, mude em `.env.docker`:

```dotenv
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=warning
```

e recrie os contêineres com `docker compose up -d`. O Master passa a exigir 2FA e o Laravel recusa
hosts diferentes do `APP_URL`. Rode a conferência de segurança:

```bash
docker compose exec app php artisan security:check-production
```

No Mac ela aponta três pendências esperadas: o `APP_URL` não é HTTPS, o cookie não é `Secure`
(o ambiente local é http) e o usuário do Postgres do Docker é administrador. No servidor, isso se
resolve com o domínio com TLS, `SESSION_SECURE_COOKIE=true` e as roles separadas da
[INFRASTRUCTURE.md](INFRASTRUCTURE.md).

## 8. Conferências da imagem (TASK-080)

```bash
docker compose exec app php -v
```

```bash
docker compose exec app sh -c "php -m | grep -E 'pdo_pgsql|intl|mbstring|bcmath|gd|zip|OPcache'"
```

```bash
docker compose exec app whoami
```

O último deve responder `www-data`: a aplicação não roda como root. O `composer check-platform-reqs`
roda dentro do build e interrompe a construção se faltar alguma extensão.

## 9. Problemas comuns

- **Erro dizendo que `.env.docker` não existe**: faltou o passo 1 da seção 5.
- **`ERRO: APP_KEY não definida`** nos logs: faltou o passo 2 da seção 5.
- **Porta 8080 ou 5433 ocupada**: troque o número da esquerda em `ports:` no `compose.yaml`, por
  exemplo `"127.0.0.1:8090:8080"`, e ajuste o `APP_URL` em `.env.docker`.
- **Página sem estilo ou links sem a porta**: confira se `APP_URL` em `.env.docker` tem a mesma
  porta que você abre no navegador.

## 10. Registro da validação

| Data | O que foi feito | Resultado |
|---|---|---|
| 2026-12-09 | `docker compose up -d --build` no Mac (Docker Desktop 29.7.2, 4 CPUs, 3,8 GB) | Imagem `php:8.5-fpm` construída (PHP 8.5.13, ~690 MB); app e db `healthy`. |
| 2026-12-09 | Extensões, usuário e plataforma | `pdo_pgsql`, `intl`, `mbstring`, `bcmath`, `gd`, `zip`, OPcache presentes; processo como `www-data`; `composer check-platform-reqs --no-dev` OK no build; imagem final sem Composer nem Node. |
| 2026-12-09 | Migrations, login e painel | Migrations aplicadas no Postgres 17; login do Master em `/admin` com CSS e JS carregando. |
| 2026-12-09 | Agendador e fila | `appointments:expire-reservations` e `appointments:queue-reminders` executados pelo `scheduler`; job enfileirado processado pelo contêiner `queue`. |
| 2026-12-09 | Ensaio com `APP_ENV=production` | Host forjado recusado (400); `X-Powered-By` oculto; `security:check-production` com as três pendências esperadas no Mac (HTTPS, cookie Secure, role do Postgres). |
| 2026-12-09 | Suíte fora do Docker | `php -d memory_limit=1G vendor/bin/phpunit`: 388 testes, 2860 asserções, todos passando. |
