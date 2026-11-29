# Barber Manager

Plataforma **SaaS multi-tenant** para gestão de barbearias (agenda, clientes, profissionais,
serviços, financeiro, caixa, comissões, estoque, fidelização, portal de agendamento, planos e
assinaturas).

> **Status atual:** FASE 01 (Fundação e arquitetura) em andamento.
> Consulte [docs/PROJECT_STATUS.md](docs/PROJECT_STATUS.md) para o estado real.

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
