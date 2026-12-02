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
