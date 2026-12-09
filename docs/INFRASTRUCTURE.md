# INFRASTRUCTURE — Diagnóstico do ambiente e pendências

_Registro do diagnóstico da TASK-001 (2026-11-29)._

## 1. Ambiente de desenvolvimento (verificado)

| Item | Resultado |
|---|---|
| Sistema | macOS (arm64) |
| PHP | **8.5.8** (Laravel Herd) |
| Extensões PHP relevantes | `pdo_pgsql`, `pgsql`, `pdo_mysql`, `mysqli`, `mbstring`, `intl`, `gd`, `zip`, `bcmath`, `openssl`, `imagick`, `redis` (presentes) |
| Composer | **2.11.2** |
| Laravel Installer | 5.33.0 |
| Node.js | **padrão 14.18.0 (incompatível/quebrado)**; versões disponíveis: 18, 20, **22.23.2** |
| npm | 10.9.8 (com Node 22) |
| PostgreSQL (dev) | **PostgreSQL 17** em `127.0.0.1:**5432** — **em execução**; banco `barber_manager` (testes: `barber_manager_test`), usuário `postgres` |
| Docker | 29.7.2 (Docker Desktop) |
| Git | configurado (Eber Ortiz) · remote `origin` = github.com/ortizmas/barber-manager.git · branch `main` sem commits |
| Rede | acesso a packagist OK |

## 2. Compatibilidade da stack (validada)

| Pacote | Versão | Requisitos | Situação |
|---|---|---|---|
| `laravel/framework` | 13.44.1 | PHP ^8.2/8.3 | ✅ |
| `laravel/laravel` (esqueleto) | 13.x | PHP ^8.3 | ✅ |
| `filament/filament` | 5.12.x | PHP ^8.2 | ✅ |
| `spatie/laravel-permission` | 8.x | PHP ^8.3, illuminate ^12\|^13 | ✅ |

## 3. Banco de dados de desenvolvimento

- **PostgreSQL 17** local em `127.0.0.1:5432` (banco `barber_manager`; banco de testes
  `barber_manager_test`), usuário `postgres`. O `.env` aponta para essa instância
  (`DB_CONNECTION=pgsql`). As credenciais ficam **somente** no `.env` (nunca versionado).
- Criar o banco de testes uma única vez, se ainda não existir:

```bash
php -r '$p=pg_connect("host=127.0.0.1 port=5432 dbname=postgres user=postgres password=SEU_PASSWORD"); pg_query($p,"CREATE DATABASE barber_manager_test");'
```

- Migrations e seed:

```bash
php artisan migrate        # aplica as migrations no banco da aplicação
php artisan db:seed        # cria perfis e permissões
```

> **Legado:** o container Docker `bm-mysql` (MySQL 8, porta 3307) não é mais utilizado após a adoção
> do PostgreSQL ([ADR-005](decisions/ADR-005-postgresql.md)). Pode ser removido.

## 4. Node.js

- O Node padrão do sistema é **14.18.0**, incompatível com Vite 8 (exige Node ≥ 20.19/22.12).
- Solução adotada: `.nvmrc` fixando **Node 22** (`nvm use`) e execução do build com Node 22.23.2.
- Não é necessário Node em produção (assets são compilados antes do deploy).

## 5. Pendências de infraestrutura (produção)

> **Provedor de produção em revisão ([ADR-005](decisions/ADR-005-postgresql.md)).** A hospedagem
> compartilhada **Hostinger Premium não oferece PostgreSQL**. Antes do go-live é necessário
> **definir um provedor que suporte PostgreSQL** (ex.: VPS ou PostgreSQL gerenciado).

Não inventar capacidades da hospedagem. Itens a **confirmar** junto ao provedor escolhido:

- [ ] Versão do **PostgreSQL** disponível.
- [ ] Versão do PHP disponível e selecionável.
- [ ] Extensões PHP necessárias habilitadas (incluindo `pdo_pgsql`).
- [ ] Disponibilidade de SSH.
- [ ] Disponibilidade e frequência dos **Cron Jobs**.
- [ ] Configuração do **document root** (apontar para `public/`).
- [ ] Permissões de arquivos/diretórios e suporte a `storage:link`.
- [ ] Limites de recursos (memória, tempo de execução, processos).
- [ ] Envio de e-mail (SMTP) e limites.

Enquanto não confirmado, **não** afirmar limites de capacidade da hospedagem. Ver
[DEPLOY_HOSTINGER.md](DEPLOY_HOSTINGER.md).

## Backup e recuperação

O [procedimento de backup e restauração](BACKUP_RESTORE.md) cobre dump PostgreSQL, verificação SHA-256, recuperação em banco isolado e cópia dos discos locais. A frequência, a retenção e o armazenamento externo serão definidos no ambiente de produção.

## Pré-verificação de segurança da publicação

Execute `php artisan security:check-production` no ambiente que será publicado, usando as
credenciais de execução da aplicação. O comando só consulta configuração e metadados do
PostgreSQL. Ele verifica ambiente, HTTPS em `APP_URL`, debug, cookies e privilégios elevados da
conta de banco. Configure o domínio público exato em `APP_URL`, use `APP_DEBUG=false`,
`SESSION_SECURE_COOKIE=true` e mantenha `public/` como raiz web. Em conexões PostgreSQL remotas,
configure TLS com verificação do servidor usando `DB_SSLMODE=verify-full` e uma CA confiável.

Use uma role de migração proprietária do esquema e uma role de execução com acesso apenas aos
objetos da aplicação. O exemplo abaixo pressupõe roles já provisionadas pelo DBA e deve ser
adaptado ao banco dedicado. Configure credenciais separadamente com o provedor.

```sql
GRANT USAGE ON SCHEMA public TO barber_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO barber_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO barber_app;
ALTER DEFAULT PRIVILEGES FOR ROLE barber_migrator IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO barber_app;
ALTER DEFAULT PRIVILEGES FOR ROLE barber_migrator IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO barber_app;
```

Mantenha a conta `barber_app` sem propriedade sobre o banco, sem permissão de criar objetos no esquema e sem `SUPERUSER`, `CREATEDB`, `CREATEROLE`, `REPLICATION` e
`BYPASSRLS`, sem participação em roles de administração. Use a conta de migrações somente
durante a implantação. Valide as permissões efetivas e o isolamento em homologação.

### Ativação do segundo fator no Master

A MFA por aplicativo é obrigatória no painel Master em produção (`APP_ENV=production`). Nos
demais ambientes ela é opcional: cada conta Master pode ativá-la ou desativá-la em **Perfil**,
e o código só é pedido a quem ativou. Para exigi-la em homologação, defina
`MASTER_MFA_REQUIRED=true`. Antes da abertura pública,
valide o cadastro dos administradores com o perfil Master, configure seus autenticadores e
guarde os códigos de recuperação em um local seguro. Invalide as sessões administrativas que
foram criadas antes da ativação e confira o acesso em homologação.

### Redação de links sensíveis

Configure proxy, servidor web e serviços de observabilidade para não armazenar query strings
nem segmentos com tokens de convite, confirmação e recuperação de senha. No Nginx, por exemplo,
substitua o formato de acesso do virtual host por um formato com caminho redigido:

```nginx
map $uri $barber_audit_path {
    ~^/convite/                         /convite/[redigido];
    ~^/confirmar-agendamento/           /confirmar-agendamento/[redigido];
    ~^/(admin|painel)/password-reset/    /password-reset/[redigido];
    default                             $uri;
}

log_format barber_redacted '$remote_addr $request_method $barber_audit_path $status';
```

Defina `access_log` no virtual host usando `barber_redacted` e confirme que formatos anteriores
não gravam as mesmas requisições. Aplique a mesma redação em logs de erros, no CDN e no APM,
sem registrar o corpo de formulários de autenticação. Confirme a redação com links fictícios em
homologação. O exemplo depende de configuração do servidor e não é ativado pelo Laravel.
