# Barber Manager

Plataforma **SaaS multi-tenant** para gestão de barbearias (agenda, clientes, profissionais,
serviços, financeiro, caixa, comissões, estoque, fidelização, portal de agendamento, planos e
assinaturas).

Consulte o [status do projeto](docs/PROJECT_STATUS.md) para acompanhar a fase atual.

## Requisitos de desenvolvimento

- PHP 8.3+ (ambiente atual: 8.5)
- Composer 2
- Node.js 22 (ver `.nvmrc`) e npm
- PostgreSQL 17

## Instalação local

```bash
# dependências PHP
composer install

# ambiente
cp .env.example .env
php artisan key:generate

# banco (ajuste DB_* no .env)
php artisan migrate

# dependências de frontend e build
nvm use            # usa a versão do .nvmrc (22)
npm install
npm run build
```

## Execução

```bash
php artisan serve          # servidor de desenvolvimento
npm run dev                # Vite em watch
```

## Acessos principais

Com o servidor local em execução, use `http://localhost:8000` como endereço base.

| Área | Rota | Acesso |
|---|---|---|
| Painel Master | [`/admin`](http://localhost:8000/admin) | Administração da plataforma |
| Login do Master | [`/admin/login`](http://localhost:8000/admin/login) | Administradores da plataforma |
| Painel da barbearia | `/painel/{slug}` | Equipe da barbearia |
| Login da barbearia | [`/painel/login`](http://localhost:8000/painel/login) | Equipe da barbearia |
| Portal de agendamento | `/agendar/{slug}` | Clientes, quando o portal estiver habilitado |

Substitua `{slug}` pelo identificador da empresa. Por exemplo, para `barbearia-central`,
use [`/painel/barbearia-central`](http://localhost:8000/painel/barbearia-central) para o painel
e [`/agendar/barbearia-central`](http://localhost:8000/agendar/barbearia-central) para o portal.

Na barra lateral da barbearia, **Relatórios** reúne os relatórios financeiros e gerenciais.
Em **Empresa**, o atalho para o portal aparece quando ele está disponível.

## Qualidade

```bash
php artisan test           # suíte de testes (PHPUnit)
vendor/bin/pint            # padronização de código
```

## Documentação

- [AGENTS.md](AGENTS.md) — regras permanentes do projeto
- [docs/PROJECT_OVERVIEW.md](docs/PROJECT_OVERVIEW.md) — visão geral e escopo
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — arquitetura
- [docs/ROADMAP.md](docs/ROADMAP.md) — fases e tarefas
- [docs/PROJECT_STATUS.md](docs/PROJECT_STATUS.md) — status atual
- [docs/INFRASTRUCTURE.md](docs/INFRASTRUCTURE.md) — diagnóstico do ambiente e pendências
- [docs/DEPLOY_HOSTINGER.md](docs/DEPLOY_HOSTINGER.md) — implantação
