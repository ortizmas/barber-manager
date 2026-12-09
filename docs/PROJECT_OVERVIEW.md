# PROJECT OVERVIEW — Barber Manager

## 1. Visão

O **Barber Manager** é uma plataforma **SaaS multi-tenant** para gestão de barbearias. Diversas
empresas (tenants) compartilham a mesma aplicação de forma independente e segura, com isolamento de
dados, permissões granulares, planos comerciais e portal público de agendamento.

Nome comercial configurável — sem referências fixas espalhadas pelo código.

## 2. Escopo funcional (alto nível)

Cada barbearia pode possuir: unidades, proprietários, gerentes, recepcionistas, barbeiros,
clientes, serviços, agenda, financeiro, estoque, comissões, fidelização, portal público de
agendamento, configurações, identidade visual e assinatura SaaS.

O **Administrador Master** administra a plataforma: empresas, planos, assinaturas, pagamentos,
usuários, limites e indicadores.

## 3. Interfaces

| Painel | URL | Papel |
|---|---|---|
| Master | `/admin` | Administração global do SaaS |
| Barbearia | `/painel/{tenant:slug}` | Operação da empresa |
| Portal de agendamento | `/agendar/{tenant:slug}` | Público (Blade + Livewire + Alpine + Tailwind) |

## 4. Perfis de acesso

Administrador Master · Proprietário · Gerente · Recepcionista · Barbeiro · Cliente.
Permissões granulares (ex.: `customers.view`, `appointments.create`, `financial.view`,
`commissions.view`, `reports.export`, `settings.manage`).

## 5. Restrições e premissas

- Produção inicial: **VPS da Hostinger no Brasil com Coolify**, aplicação em contêiner Docker e
  PostgreSQL 17 ([ADR-006](decisions/ADR-006-hosting.md)). Sem Redis/workers permanentes em produção.
- Monólito modular, um banco de dados, isolamento por `tenant_id`.
- Persistir em UTC; exibir no fuso da barbearia.
- pt-BR na interface; inglês no código.
- Conformidade com **LGPD** desde o início.

## 6. Documentos relacionados

- [ARCHITECTURE.md](ARCHITECTURE.md) · [ROADMAP.md](ROADMAP.md) · [TASKS.md](TASKS.md)
- [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) · [PROJECT_STATUS.md](PROJECT_STATUS.md)
- [INFRASTRUCTURE.md](INFRASTRUCTURE.md) · [DEPLOY_VPS_COOLIFY.md](DEPLOY_VPS_COOLIFY.md)
- [decisions/](decisions/) — ADRs
