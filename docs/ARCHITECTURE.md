# ARCHITECTURE — Barber Manager

> Status: **em definição (FASE 01)**. Este documento descreve a arquitetura-alvo e o que já existe.

## 1. Estilo arquitetural

**Monólito modular multi-tenant**:

- Uma única aplicação Laravel 13.
- Um único banco de dados (PostgreSQL) — sem banco por tenant nesta fase.
- Múltiplas empresas (tenants) e múltiplas unidades por empresa.
- Isolamento de dados por `tenant_id`.
- Administração global da plataforma (painel Master) separada da operação por empresa.
- Sem microsserviços. Sem Stancl Tenancy nesta fase.

O isolamento **não** pode depender apenas do Filament: haverá contexto, middleware, scopes,
policies e validações no backend.

## 2. Camadas e responsabilidades

| Camada | Responsabilidade |
|---|---|
| HTTP (Controllers/Requests) | Entrada/saída, validação de formato, autorização |
| Livewire / Filament | Interface; **sem** regra de negócio |
| Actions | Operações atômicas específicas |
| Services | Processos de negócio (orquestração + transações) |
| Domain | Regras e modelos de domínio por módulo |
| Policies | Autorização por recurso, sempre no backend |
| Support/Tenancy | Contexto, resolução, escopo e helpers de tenant |
| Jobs / Events / Listeners | Processamento assíncrono e desacoplamento |

## 3. Estrutura de diretórios (alvo)

```text
app/
├── Actions/
├── Console/
├── Domain/           # regras por módulo (Tenancy, Customers, Scheduling, Financial, ...)
├── Enums/
├── Events/  Exceptions/
├── Filament/         # Admin (Master) e Tenant
├── Http/             # Controllers, Middleware, Requests
├── Jobs/  Listeners/
├── Livewire/
├── Models/
├── Notifications/
├── Policies/
├── Providers/
├── Services/
└── Support/Tenancy/
```

A estrutura é criada **conforme a necessidade real** de cada módulo — evitar diretórios vazios.

## 4. Multi-tenancy (alvo)

Componentes previstos: `Tenant`, `TenantContext`, `TenantResolver`, `TenantMiddleware`,
`TenantScope` / `BelongsToTenant`, Policies de tenant, vínculo usuário↔empresa↔unidade, validação de
assinatura, controle de limites do plano e auditoria.

Resolução do tenant por: usuário autenticado → vínculo com a empresa → slug → contexto do painel →
rota pública (quando aplicável). Nunca confiar apenas em `tenant_id` do frontend.

> Detalhes serão consolidados em `docs/TENANCY.md` durante a FASE 02.

## 5. Estado atual (implementado)

- Laravel 13.44.1 instalado; `APP_LOCALE=pt_BR`; nome `Barber Manager`.
- Filament 5 com painel `admin` em `/admin`.
- Spatie Laravel Permission 8 (config e migration publicados).
- PostgreSQL configurado; migrations base executadas (`users`, `cache`, `jobs`).
- Frontend: Vite 8 + Tailwind 4 compilando (Node 22).
- PHPUnit 12 configurado; suíte base passando.

## 6. Decisões arquiteturais

Ver [docs/decisions/](decisions/): ADR-001 (arquitetura), ADR-002 (tenancy), ADR-003 (banco — MySQL,
substituída), ADR-004 (deploy), ADR-005 (banco — PostgreSQL).
