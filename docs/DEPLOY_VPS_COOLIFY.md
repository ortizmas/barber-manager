# DEPLOY — Hostinger Premium

> **Provedor de produção em revisão ([ADR-005](decisions/ADR-005-postgresql.md)).** A Hostinger
> Premium (hospedagem compartilhada) **não oferece PostgreSQL**, que é o banco adotado pelo projeto
> (dev e produção). Os passos abaixo descrevem o **layout genérico de hospedagem compartilhada** e
> serão aplicáveis ao provedor definitivo assim que escolhido. Ver [INFRASTRUCTURE.md](INFRASTRUCTURE.md).

## 1. Estrutura preferencial

```text
domains/
└── dominio.com.br/
    ├── laravel/                 # aplicação (fora do acesso público)
    │   ├── app/ bootstrap/ config/ database/ resources/ routes/ storage/ vendor/
    │   ├── artisan
    │   └── .env
    └── public_html/             # document root
        ├── index.php            # ajustar caminhos para ../laravel
        ├── .htaccess
        ├── build/               # assets do Vite
        └── assets/
```

Preferir apontar o **document root** diretamente para a pasta `public/` do Laravel quando possível.
Caso não seja, manter arquivos privados fora de `public_html` e ajustar `index.php`.

## 2. Variáveis de produção (referência)

```dotenv
APP_NAME="Barber Manager"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://dominio.com.br
APP_LOCALE=pt_BR
APP_FALLBACK_LOCALE=pt_BR

DB_CONNECTION=pgsql
DB_HOST=localhost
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
```

Manter `.env.example` **sem** credenciais reais.

## 3. Comandos de deploy

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
```

Build de assets (executar antes do upload):

```bash
npm ci
npm run build
```

Avaliar (conforme suporte da hospedagem):

```bash
php artisan storage:link
php artisan filament:optimize
```

- `APP_KEY`: gerar **uma única vez** por ambiente. Nunca regenerar em produção sem avaliar impacto.

## 4. Cron / filas

```bash
php artisan schedule:run
php artisan queue:work database --stop-when-empty --max-time=50 --timeout=40 --tries=3
```

- Configurar `retry_after` coerente com o `timeout`.
- Usar `withoutOverlapping`/locks para evitar execuções simultâneas indevidas.
- Documentar a **frequência real** de Cron disponível no plano contratado.

## 5. Checklist a documentar antes do go-live

- [ ] Domínio e SSL.
- [ ] Versão/configuração do PHP.
- [ ] Banco de dados e credenciais.
- [ ] Cron Jobs (frequência real).
- [ ] E-mail (SMTP).
- [ ] Permissões de diretórios.
- [ ] Build/publicação dos assets (Vite e Filament).
- [ ] Backups e retenção.
- [ ] Procedimento de atualização, rollback e restauração.

> Antes de migrations em produção: **exigir backup** e revisão das alterações. Não executar comandos
> destrutivos em produção sem autorização.
