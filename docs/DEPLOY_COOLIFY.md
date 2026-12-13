# Deploy em produção com Coolify

Este guia registra como o Barber Manager foi publicado na VPS com Coolify
([ADR-006](decisions/ADR-006-hosting.md), [TASK-080](tasks/TASK-080.md)), os problemas
encontrados no caminho e como cada um foi resolvido. Use-o para refazer o ambiente do zero, para
criar um ambiente de homologação ou para diagnosticar um deploy que falhou.

A imagem é a mesma testada no Mac ([DOCKER_LOCAL.md](DOCKER_LOCAL.md)). A diferença é que, no
servidor, o Coolify substitui o `compose.yaml`: o banco é um recurso separado, o agendador e a
fila viram Scheduled Tasks e o Traefik do Coolify cuida do HTTPS.

## 1. Visão geral

| Item | Valor em produção |
|---|---|
| Servidor | VPS Hostinger KVM 2, Ubuntu 24.04 |
| Coolify | v4.7.x, servidor "This Machine" |
| Painel do Coolify | <https://coolify.flexcodlabs.cloud> |
| Sistema | <https://agenda.flexcodlabs.cloud> (`/admin` Master, `/painel` barbearia) |
| Projeto / ambiente no Coolify | `Barber Manager` / `production` |
| Banco | Recurso PostgreSQL 17 (`postgres:17-alpine`), banco `barber-db`, sem acesso público |
| Aplicação | Repositório `ortizmas/barber-manager`, branch `main`, build pack **Dockerfile**, porta **8080** |
| Fonte do código | GitHub App `barber-app`, instalado só neste repositório |

```
Internet ──443──▶ Traefik (Coolify) ──http:8080──▶ contêiner app (Nginx + PHP-FPM)
                                                        │
                    Scheduled Tasks (todo minuto) ──────┤  schedule:run / queue:work
                                                        │
                                                        ▼
                                          barber-db (PostgreSQL 17, rede interna)
```

O banco fica numa rede interna do Docker. Só os contêineres do Coolify chegam nele, e nenhuma
porta dele fica aberta para a internet.

## 2. Banco de dados

### 2.1 Criação

No Coolify: **Projects → Barber Manager → production → + New → PostgreSQL**.

- Imagem: `postgres:17-alpine`.
- **Make it publicly available**: desligado.
- O usuário administrador criado pelo Coolify (`POSTGRES_USER`) é **superusuário**. Ele serve só
  para administrar e para os backups. O sistema **nunca** usa esse usuário (ver 2.3).
- O **nome interno** do contêiner (ex.: `jaliiedfbbwifoptjp5f9nkz`) é o `DB_HOST` da aplicação.

### 2.2 Backup

**barber-db → Backups → + Add**:

| Campo | Valor |
|---|---|
| Database selection | Specific databases |
| Databases to back up | **`barber-db`** (remova o `postgres`, que vem preenchido e é um banco vazio) |
| Frequency | `daily` |
| Timezone | `America/Sao_Paulo` |
| S3 | desligado por enquanto (backup fica na própria VPS) |

Depois de salvar, clique em **Back Up Now** e confira uma execução com status **success**.
Faça um backup manual antes de qualquer mudança de permissões ou migration arriscada.

> Pendência: o backup ainda fica no mesmo disco da VPS. Para sobreviver à perda do servidor,
> configure um destino S3 (ex.: Backblaze B2, Cloudflare R2) em **Settings → S3 Storages**.

### 2.3 Dois usuários: `barber_migrator` e `barber_app`

Seguindo a seção de banco da [INFRASTRUCTURE.md](INFRASTRUCTURE.md):

| Usuário | Para quê | Permissões |
|---|---|---|
| `barber_migrator` | Só as migrations, no pós-deploy | Dono do banco `barber-db`, do schema `public` e de todas as tabelas, sequências e funções. Sem `SUPERUSER`, `CREATEDB` e `CREATEROLE`. |
| `barber_app` | Site, agendador e fila | `SELECT`, `INSERT`, `UPDATE`, `DELETE` nas tabelas e `USAGE`, `SELECT` nas sequências. Não cria objetos e não é dono de nada. |

Assim, uma falha explorada no site não consegue apagar tabelas nem alterar a estrutura do banco.

**Provisionamento** (Terminal do **barber-db**, `psql -U <usuario_admin> -d barber-db`). Gere
cada senha no Mac com `openssl rand -base64 24 | tr -d '/+='` e defina com `\password`, para
ela não ficar no histórico:

```sql
CREATE ROLE barber_migrator LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
\password barber_migrator
CREATE ROLE barber_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
\password barber_app
```

**Banco novo e vazio**: passe a posse para o `barber_migrator` antes da primeira migration.

```sql
ALTER DATABASE "barber-db" OWNER TO barber_migrator;
ALTER SCHEMA public OWNER TO barber_migrator;
```

**Banco que já tem tabelas de outro dono** (foi o caso em produção: as tabelas eram do
`barber_app`). Rode tudo numa transação para o site não ficar sem acesso no meio:

```sql
BEGIN;
REASSIGN OWNED BY barber_app TO barber_migrator;
COMMIT;
```

`REASSIGN OWNED` não funciona a partir do superusuário criado pelo Coolify (ele é o dono dos
objetos do sistema). Se as tabelas forem dele, use um bloco `DO` com `ALTER TABLE ... OWNER TO`
para cada tabela do schema `public` e `ALTER FUNCTION ... OWNER TO` para as funções que não
pertencem a extensões.

**Permissões do `barber_app`** (vale nos dois casos):

```sql
BEGIN;
GRANT USAGE ON SCHEMA public TO barber_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO barber_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO barber_app;
ALTER DEFAULT PRIVILEGES FOR ROLE barber_migrator IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO barber_app;
ALTER DEFAULT PRIVILEGES FOR ROLE barber_migrator IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO barber_app;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
COMMIT;
```

O `ALTER DEFAULT PRIVILEGES` faz as tabelas criadas por migrations futuras já nascerem com
acesso para o `barber_app`. Sem ele, cada migration nova quebraria o site.

**Conferência** (Terminal da aplicação):

```bash
php artisan tinker --execute="dump(DB::selectOne('select current_user, rolsuper, rolcreatedb, rolcreaterole, rolreplication, rolbypassrls from pg_roles where rolname = current_user'));"
```

Esperado: `current_user` = `barber_app` e todos os demais `false`.

### 2.4 Conexão `pgsql_migrator`

Em `config/database.php` existe uma segunda conexão, cópia da `pgsql`, que entra como dono:

```php
'pgsql_migrator' => [
    'driver' => 'pgsql',
    'url' => env('DB_MIGRATION_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE', 'laravel'),
    'username' => env('DB_MIGRATION_USERNAME', env('DB_USERNAME')),
    'password' => env('DB_MIGRATION_PASSWORD', env('DB_PASSWORD')),
    // charset, prefix, search_path e sslmode iguais aos da conexão pgsql
],
```

- Sem `DB_MIGRATION_*` definidas (Mac, testes), ela usa o mesmo usuário da `pgsql`. Nada muda no
  desenvolvimento.
- O `url` lê `DB_MIGRATION_URL`, e não `DB_URL`, de propósito: uma `DB_URL` traz usuário e senha
  embutidos e passaria por cima do `username`/`password` do migrator.
- As migrations devem usar o `Schema` padrão, sem `Schema::connection('pgsql')` fixo. O
  `--database` troca a conexão padrão durante a execução.

## 3. Aplicação

### 3.1 Criação

1. **Integrations → GitHub App** (no v4.7 não existe mais o menu "Sources"): crie o App pelo
   fluxo **Automated installation → Register With GitHub** e instale **só** no repositório do
   projeto.
2. **+ New → Private Repository (with GitHub App)** → repositório, branch `main`, build pack
   **Dockerfile**.
3. **Ports Exposes**: `8080` (porta do Nginx dentro do contêiner).
4. **Domains**: `https://agenda.flexcodlabs.cloud` (ver seção 4).

### 3.2 Variáveis de ambiente

Em **Environment Variables**, todas na seção **Production** (não em Preview Deployments), com
**Available at Runtime** marcado e **Available at Buildtime** desmarcado. O build não precisa delas,
e assim as senhas não ficam gravadas na imagem.

```dotenv
APP_NAME="Barber Manager"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...                 # gerar com php artisan key:generate --show, exclusiva de produção
APP_URL=https://agenda.flexcodlabs.cloud
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=<nome interno do barber-db>
DB_PORT=5432
DB_DATABASE=barber-db
DB_USERNAME=barber_app
DB_PASSWORD=<senha do barber_app>
DB_MIGRATION_USERNAME=barber_migrator
DB_MIGRATION_PASSWORD=<senha do barber_migrator>

SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
MAIL_MAILER=log                    # trocar quando o envio de e-mail for configurado
```

Complete com as demais variáveis do `.env.docker.example`, usando valores de produção.
**Não** defina `RUN_MIGRATIONS=true` no servidor: quem roda as migrations é o pós-deploy.

Variável alterada só vale depois de **Redeploy**: o `docker/entrypoint.sh` gera o cache de
configuração quando o contêiner liga.

### 3.3 Comandos de deploy

Em **General → Deployment commands**:

| Campo | Valor |
|---|---|
| Pre-deployment | vazio |
| Post-deployment | `php artisan migrate --force --database=pgsql_migrator` |

- `--force` é obrigatório porque, em produção, o Laravel pede confirmação.
- `--database=pgsql_migrator` faz as migrations rodarem como dono do schema. Com o usuário
  `barber_app` elas falhariam por falta de permissão para criar tabelas.
- A saída do pós-deploy só aparece em **Deployment Logs → Show Debug Logs**.

### 3.4 Healthcheck

O `Dockerfile` tem um `HEALTHCHECK` próprio, que o Coolify usa no lugar do dele ("Using the
custom healthcheck from the Dockerfile"). A imagem não tem `curl` nem `wget`, então o teste é
feito em PHP:

```dockerfile
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD php -r '$h = parse_url(getenv("APP_URL") ?: "http://localhost", PHP_URL_HOST); $c = stream_context_create(["http" => ["header" => "Host: $h\r\n", "timeout" => 4]]); exit(@file_get_contents("http://127.0.0.1:8080/up", false, $c) === false ? 1 : 0);'
```

Ele manda o cabeçalho `Host` com o domínio do `APP_URL`. Com `APP_ENV=production`, o
`trustHosts` do `bootstrap/app.php` recusa com **400** qualquer host diferente do `APP_URL`,
inclusive `127.0.0.1`. Sem esse cabeçalho, todo deploy é desfeito como "unhealthy". Ao trocar
de domínio, basta mudar o `APP_URL`, sem mexer no código.

### 3.5 Proxy e HTTPS

O Traefik recebe HTTPS e repassa para o contêiner em HTTP. Em `bootstrap/app.php`, dentro de
`withMiddleware`:

```php
$middleware->trustProxies(at: '*');
```

Sem isso, o Laravel acha que a página é `http://`, gera os links de CSS e JS em http e o
navegador os bloqueia ("Mixed Content"): o painel abre **sem estilo**. O `*` é seguro aqui porque
o contêiner não publica porta para a internet, só o Traefik chega nele.

### 3.6 Volume de `storage/`

Em **Persistent Storage → Add Mount → Volume**:

| Campo | Valor |
|---|---|
| Name | `barber-storage` |
| Source Path | vazio |
| Destination Path | `/var/www/html/storage` |

O contêiner é recriado a cada deploy. Sem o volume, uploads, exportações e logs gravados em
`storage/` se perdem. Num volume novo, o Docker copia as pastas e o dono (`www-data`) da imagem, e
o `docker/entrypoint.sh` recria as subpastas que faltarem. O volume só entra em uso no Redeploy
seguinte ("Changes pending"). Conferência:

```bash
df -h /var/www/html/storage | tail -1     # deve mostrar um disco montado nesse caminho
ls -la /var/www/html/storage               # app, framework e logs com dono www-data
```

Para provar a persistência, grave um arquivo em `storage/app/`, faça Redeploy e confira se ele
continua lá.

### 3.7 Agendador e fila

Não há contêineres `scheduler`/`queue` permanentes como no Mac. Em **Scheduled Tasks**:

| Name | Command | Frequency |
|---|---|---|
| `scheduler` | `php artisan schedule:run` | `* * * * *` |
| `queue` | `php artisan queue:work --stop-when-empty --max-time=50` | `* * * * *` |

O campo **Container name** fica vazio. Confira de vez em quando se as execuções aparecem como
**success**.

O `schedule:run` dispara, pela agenda do Laravel (`routes/console.php`):

| Tarefa | Frequência | Para quê |
|---|---|---|
| `appointments:expire-reservations` | todo minuto | Libera reservas provisórias vencidas |
| `appointments:queue-reminders` | a cada 5 minutos | Enfileira lembretes das próximas 24 horas |
| `scheduler:heartbeat` | todo minuto | Registra que o agendador está vivo |
| `queue:prune-failed --hours=168` | diário, 00:00 | Apaga jobs com falha mais antigos que a retenção |

Para conferir no Terminal da aplicação: `php artisan schedule:list`.

### 3.8 Monitoramento do agendador e da fila

A visão geral do Painel Master (`/admin`) tem o bloco **Saúde da plataforma**
([TASK-090](tasks/TASK-090.md)), visível só para o Master:

- **Agendador (Cron)**: mostra **Funcionando** quando o último `schedule:run` foi há menos de
  5 minutos e **Parado** (em vermelho) quando passou disso ou quando nunca rodou. O registro fica
  no cache (`platform:scheduler-heartbeat`, tabela `cache`). Logo depois de um deploy, ou de um
  `php artisan cache:clear`, ele pode aparecer como Parado por até um minuto.
- **Jobs com falha**: só a contagem da tabela `failed_jobs`. O conteúdo dos jobs não aparece no
  painel, porque pode ter dados pessoais. Para investigar, no Terminal da aplicação:

```bash
php artisan queue:failed            # lista id, fila, classe e data
php artisan queue:retry <id>        # tenta de novo um job (ou: queue:retry all)
php artisan queue:forget <id>       # descarta um job que não deve ser refeito
```

A retenção dos jobs com falha é definida por `QUEUE_FAILED_RETENTION_HOURS` (padrão `168`, ou
7 dias). Alterou? Faça **Redeploy**.

Se o agendador aparecer como **Parado**: abra **Scheduled Tasks → scheduler** no Coolify, veja
se a tarefa está ativa e o log da última execução, e rode `php artisan schedule:run` no Terminal
da aplicação para ver o erro.

## 4. Domínios, painel e firewall

1. **DNS** (registros A apontando para o IP da VPS): `agenda` (sistema) e `coolify` (painel).
2. **Aplicação → Domains**: `https://agenda.flexcodlabs.cloud`. O Coolify emite o certificado
   Let's Encrypt sozinho.
3. **Settings → Instance's Domain**: `https://coolify.flexcodlabs.cloud`. Teste o login por esse
   endereço **antes** de fechar a porta 8000.
4. **GitHub App** (GitHub → Settings → Developer settings → GitHub Apps → `barber-app` → Edit):
   troque `http://<IP>:8000` por `https://coolify.flexcodlabs.cloud` em Homepage, Callback,
   Setup e Webhook URL. Teste em **Advanced → Recent Deliveries → Redeliver** (deve voltar 200).
   Sem isso, o push não dispara deploy automático.
5. **Firewall no painel da Hostinger** (não no `ufw`: o Docker publica portas por fora dele).
   Libere só TCP **22**, **80** e **443**. Ficam fechadas 8000, 6001 e 6002 (portas internas do
   Coolify) e todas as demais.

## 5. Primeiro acesso

No **Terminal** da aplicação:

```bash
php artisan migrate:status --database=pgsql_migrator   # todas como Ran
php artisan barber:master voce@example.com             # a senha aparece na tela
```

Entre em `/admin`. Em produção, o Master exige segundo fator (ver INFRASTRUCTURE.md).

## 6. Conferência de segurança

```bash
php artisan security:check-production
```

Esperado, com cinco `[OK]`:

```
[OK] Ambiente de produção
[OK] Modo de depuração desabilitado
[OK] APP_URL pública usa HTTPS
[OK] Cookies de sessão Secure e HttpOnly
[OK] Conta PostgreSQL sem privilégios administrativos
```

O último item reprova se o usuário da conexão tiver qualquer atributo de administrador, puder
criar objetos no schema `public` ou for membro do dono do banco. Por isso, só passa com a
separação da seção 2.3.

## 7. Problemas encontrados e soluções

| Sintoma no log | Causa | Solução |
|---|---|---|
| `ERRO: APP_KEY não definida` | Variável não chegou ao contêiner em execução | Variáveis na seção Production, com Available at Runtime marcado, e Redeploy |
| `Healthcheck needs a curl or wget` / unhealthy | Healthcheck do Coolify sem curl na imagem | O Dockerfile tem `HEALTHCHECK` próprio em PHP (3.4) |
| `GET /up` 400 e unhealthy | `trustHosts` recusa `127.0.0.1` | Healthcheck envia `Host` do `APP_URL` (3.4) |
| `There is no command "e" under "migrate"` | Texto quebrado no campo Post-deployment | Apagar e redigitar o comando |
| `could not translate host name` | `DB_HOST` digitado errado | Copiar o nome interno do barber-db |
| `relation "permissions" does not exist` com a migration como Ran | A migration foi registrada sem criar as tabelas (causa não identificada, provavelmente uma das execuções interrompidas do primeiro deploy) | Apagar a linha dela na tabela `migrations` e rodar `migrate` de novo (abaixo) |
| Painel sem CSS em HTTPS | Laravel não confiava no proxy | `trustProxies(at: '*')` (3.5) |
| `[FALHA] Cookies de sessão Secure e HttpOnly` | `SESSION_SECURE_COOKIE` sem Redeploy | Conferir a variável e fazer Redeploy |
| `[FALHA] Conta PostgreSQL sem privilégios administrativos` | Sistema usando o superusuário ou o dono das tabelas | Separar `barber_migrator`/`barber_app` (2.3) |

Refazer uma migration marcada como Ran sem ter criado nada (só em banco sem dados importantes,
e depois de um backup):

```bash
php artisan tinker --execute="DB::connection('pgsql_migrator')->table('migrations')->where('migration', '<nome_da_migration>')->delete();"
php artisan migrate --force --database=pgsql_migrator
```

Comandos úteis no Terminal da aplicação:

| Quero... | Comando |
|---|---|
| Ver ambiente, debug e URL | `php artisan about --only=environment` |
| Ver um valor de configuração | `php artisan config:show session.secure` |
| Ver tabelas e usuário do banco | `php artisan db:show` |
| Ver migrations | `php artisan migrate:status --database=pgsql_migrator` |

## 8. Pendências

- Destino S3 externo para os backups do banco.
- Envio real de e-mail (`MAIL_MAILER` e credenciais do provedor).
- Investigar por que a migration de permissões foi registrada sem criar as tabelas no primeiro
  deploy, antes de criar outros ambientes.
- Restringir o `barber_migrator` para ser usado só durante o deploy (hoje a senha dele fica nas
  variáveis da aplicação, para o pós-deploy funcionar).
