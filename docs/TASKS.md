# TASKS — Barber Manager

Detalhamento do estado das tarefas. A visão resumida por fase está em [ROADMAP.md](ROADMAP.md).

## FASE 01 — Fundação e arquitetura

| ID | Tarefa | Status | Observações |
|---|---|---|---|
| TASK-001 | Diagnóstico do ambiente | ✅ Concluída | Ver [INFRASTRUCTURE.md](INFRASTRUCTURE.md) |
| TASK-002 | Instalação e configuração do Laravel 13 | ✅ Concluída | Laravel 13.44.1; `APP_LOCALE=pt_BR` |
| TASK-003 | Configuração do banco de dados | ✅ Concluída | PostgreSQL 17 (local: 127.0.0.1:5432) |
| TASK-004 | Instalação das dependências | ✅ Concluída | Filament 5, Spatie Permission 8; PHPUnit/Pint já inclusos |
| TASK-005 | Configuração do Filament | ✅ Concluída | Painel `admin` em `/admin` |
| TASK-006 | Estrutura modular do projeto | ✅ Concluída | Diretórios criados por módulo (sem diretórios vazios) |
| TASK-007 | Design System | ✅ Concluída | Tokens da paleta em `app.css`; primary do Filament |
| TASK-008 | Documentação arquitetural | ✅ Concluída | `docs/` + ADRs + `AGENTS.md` |

## FASE 02 — Multi-tenancy e autenticação

| ID | Tarefa | Status | Observações |
|---|---|---|---|
| TASK-009 | Modelagem de tenants | ✅ Concluída | `Tenant` (slug, status, timezone, moeda, SoftDeletes) + migration + factory |
| TASK-010 | Modelagem de unidades (branches) | ✅ Concluída | `Branch` com `BelongsToTenant`, unicidade `(tenant_id, name)` |
| TASK-011 | TenantContext | ✅ Concluída | Singleton `set/get/id/has/forget/run` |
| TASK-012 | TenantResolver e middleware | ✅ Concluída | Resolve por rota/usuário; `EnsureTenantContext` (alias `tenant`) |
| TASK-013 | TenantScope e proteção de dados | ✅ Concluída | Global scope + `1 = 0` sem contexto; falha segura ao criar |
| TASK-014 | Autenticação | ✅ Concluída | Painel Master `/admin`; `canAccessPanel` restrito a master ativo; login/logout |
| TASK-015 | Perfis e permissões | ✅ Concluída | 5 perfis e 33 permissões (Spatie); `RolePermissionSeeder` |
| TASK-016 | Vínculos entre usuários, empresas e unidades | ✅ Concluída | `users.tenant_id` + pivot `branch_user` |
| TASK-017 | Testes de isolamento multi-tenant | ✅ Concluída | `TenantIsolationTest` (2+ tenants, IDOR, falha segura) |

## FASE 03 — Painéis administrativos

| ID | Tarefa | Status | Observações |
|---|---|---|---|
| TASK-018 | Painel Master | ✅ Concluída | Grupo de navegação `Plataforma`: **Empresas** (`TenantResource`), **Usuários da plataforma** (`PlatformUsers`) e **Usuários por empresa** (`TenantUsers`, com vínculo a unidades); policies `TenantPolicy`/`UserPolicy` |
| TASK-019 | Dashboard Master | ✅ Concluída | `MasterStatsOverview` (empresas, unidades, usuários da plataforma e de empresas) |
| TASK-020 | Cadastro de empresas | ✅ Concluída | Actions `CreateTenant`/`UpdateTenant` (regras de negócio fora do Filament), validação de **CNPJ** (`Support\Documents\Cnpj` + `Rules\Cnpj`), slug único, trial configurável (`config/tenant.php`) |
| TASK-021 | Onboarding de empresas | ✅ Concluída | Action `OnboardTenant`: cria empresa + unidade principal + proprietário (`role owner`) em transação e envia **convite por e-mail** com rota assinada e página de aceite própria |
| TASK-022 | Cadastro de unidades | ✅ Concluída | CRUD de unidades no painel **Master** (grupo `Plataforma`), escopado por empresa; Actions `CreateBranch`/`UpdateBranch` (normalização em `Concerns\NormalizesBranchData`), `BranchPolicy` e validação de CNPJ |
| TASK-023 | Painel da barbearia | ✅ Concluída | Painel Filament `app` em `/painel/{tenant:slug}`; `User` implementa `HasTenants` (`canAccessTenant`/`getTenants`); tenancy nativa usada apenas para rota/URL, isolamento mantido por `EnsureTenantContext` |
| TASK-024 | Layout administrativo profissional | ✅ Concluída | Design system em `resources/css/tokens.css` (fonte única); tema Filament compartilhado `resources/css/filament/theme.css` (sidebar escura `ink` e destaques verdes) aplicado aos painéis `admin` e `app` via `viteTheme`; fonte Instrument Sans, largura total e sidebar lateral recolhível, com hierarquia revisada no modo expandido |

## Próximas tarefas desbloqueadas

- [TASK-025 — Configurações da empresa](tasks/TASK-025.md) — `COMPLETED`.

## FASE 04 — Cadastros operacionais

- [TASK-026 — Cadastro de clientes](tasks/TASK-026.md) — `COMPLETED`.

- [TASK-027 — Cadastro de profissionais](tasks/TASK-027.md) — `COMPLETED`.
- [TASK-028 — Cadastro de categorias de serviços](tasks/TASK-028.md) — `COMPLETED`.
- [TASK-029 — Cadastro de serviços](tasks/TASK-029.md) — `COMPLETED`.
- [TASK-030 — Relacionamento entre profissionais e serviços](tasks/TASK-030.md) — `COMPLETED`.
- [TASK-031 — Horários de trabalho](tasks/TASK-031.md) — `COMPLETED`.
- [TASK-032 — Bloqueios e indisponibilidades](tasks/TASK-032.md) — `COMPLETED`.

## FASE 05 — Agenda

- [TASK-033 — Motor de disponibilidade](tasks/TASK-033.md) — `COMPLETED`.
- [TASK-034 — Modelagem de agendamentos](tasks/TASK-034.md) — `COMPLETED`.
- [TASK-035 — Prevenção de conflitos](tasks/TASK-035.md) — `COMPLETED`.
- [TASK-036 — Calendário administrativo](tasks/TASK-036.md) — `COMPLETED`.
- [TASK-037 — Fluxo de atendimento](tasks/TASK-037.md) — `COMPLETED`.
- [TASK-038 — Cancelamento e reagendamento](tasks/TASK-038.md) — `COMPLETED`.
- [TASK-039 — Portal público](tasks/TASK-039.md) — `COMPLETED`.
- [TASK-040 — Confirmação de agendamentos](tasks/TASK-040.md) — `COMPLETED`.
- [TASK-041 — Testes de concorrência](tasks/TASK-041.md) — `COMPLETED`.

## FASE 06 — Financeiro

- [TASK-042 — Categorias financeiras](tasks/TASK-042.md) — `COMPLETED`.
- [TASK-043 — Métodos de pagamento](tasks/TASK-043.md) — `COMPLETED`.
- [TASK-044 — Receitas e despesas](tasks/TASK-044.md) — `COMPLETED`.
- [TASK-045 — Contas a pagar e receber](tasks/TASK-045.md) — `COMPLETED`.
- [TASK-046 — Abertura e fechamento de caixa](tasks/TASK-046.md) — `COMPLETED`.
- [TASK-047 — Pagamentos de atendimentos](tasks/TASK-047.md) — `COMPLETED`.
- [TASK-048 — Comissões](tasks/TASK-048.md) — `COMPLETED`.
- [TASK-049 — Pagamento de comissões](tasks/TASK-049.md) — `COMPLETED`.
- [TASK-050 — Relatórios financeiros](tasks/TASK-050.md) — `COMPLETED`.

## FASE 07 — Estoque e fidelização

- [TASK-051 — Cadastro de produtos](tasks/TASK-051.md) — `COMPLETED`.
- [TASK-052 — Cadastro de fornecedores](tasks/TASK-052.md) — `COMPLETED`.
- [TASK-053 — Movimentações de estoque](tasks/TASK-053.md) — `COMPLETED`.
- [TASK-054 — Controle de saldo](tasks/TASK-054.md) — `COMPLETED`.
- [TASK-055 — Compras e vendas](tasks/TASK-055.md) — `COMPLETED`.
- [TASK-056 — Programa de fidelidade](tasks/TASK-056.md) — `COMPLETED`.
- [TASK-057 — Cupons](tasks/TASK-057.md) — `COMPLETED`.
- [TASK-058 — Clube de assinatura da barbearia](tasks/TASK-058.md) — `COMPLETED`.

## FASE 08 — Comercialização SaaS

- [TASK-059 — Cadastro de planos SaaS](tasks/TASK-059.md) — `COMPLETED`.
- [TASK-060 — Cadastro de assinaturas SaaS](tasks/TASK-060.md) — `COMPLETED`.
- [TASK-061 — Controle de funcionalidades e limites](tasks/TASK-061.md) — `COMPLETED`.
- [TASK-062 — Período de teste](tasks/TASK-062.md) — `COMPLETED`.
- [TASK-063 — Upgrade e downgrade](tasks/TASK-063.md) — `COMPLETED`.
- [TASK-064 — Integração com gateway de pagamento](tasks/TASK-064.md) — `PENDING_VALIDATION`.
- [TASK-065 — Webhooks](tasks/TASK-065.md) — `PENDING_VALIDATION`.
- [TASK-066 — Controle de inadimplência](tasks/TASK-066.md) — `COMPLETED`.

## FASE 09 — Integrações e indicadores

- [TASK-067 — Notificações internas](tasks/TASK-067.md) — `COMPLETED`.
- [TASK-068 — Notificações por e-mail](tasks/TASK-068.md) — `COMPLETED`.
- [TASK-069 — Integração com WhatsApp](tasks/TASK-069.md) — `COMPLETED`.
- [TASK-070 — Lembretes automáticos](tasks/TASK-070.md) — `COMPLETED`.
- [TASK-071 — Dashboard operacional](tasks/TASK-071.md) — `COMPLETED`.
- [TASK-072 — Relatórios gerenciais](tasks/TASK-072.md) — `COMPLETED`.
- [TASK-073 — Exportações](tasks/TASK-073.md) — `COMPLETED`.

## FASE 10 — Produção

- [TASK-074 — Auditoria de segurança](tasks/TASK-074.md) — `COMPLETED`.

- [TASK-075 — Revisão de LGPD](tasks/TASK-075.md) — `COMPLETED`.
- [TASK-076 — Otimização de consultas](tasks/TASK-076.md) — `COMPLETED`.
- [TASK-077 — Testes completos](tasks/TASK-077.md) — `COMPLETED`.
- [TASK-078 — Revisão de responsividade](tasks/TASK-078.md) — `COMPLETED`.
- [TASK-079 — Backup e restauração](tasks/TASK-079.md) — `COMPLETED`.

## Ajustes adicionais

- [Correções da auditoria de segurança](tasks/APPSEC-REMEDIATION.md) — `PENDING_VALIDATION`.

- [Revisão de UI/UX dos painéis](UI_DESIGN_SYSTEM.md#padrões-dos-painéis) — `COMPLETED`.

- [Acesso do Master em modo suporte](tasks/ADMIN-SUPPORT.md) — `COMPLETED`.

- [Usuários no painel da empresa](tasks/COMPANY-USERS.md) — `COMPLETED`.

## Confirmação de reservas pelo portal

- [TASK-084 — Reserva provisória e prazo por empresa](tasks/TASK-084.md) — `COMPLETED`.
  Depende de TASK-039 e TASK-040. Criar a configuração de prazo por empresa e registrar o vencimento em UTC para novos agendamentos do portal. O prazo deve terminar antes do atendimento. Enquanto estiver válida, a reserva pendente ocupa o horário e o portal mostra **Aguardando confirmação** e o prazo no fuso da empresa. Preservar o fluxo administrativo e os agendamentos existentes.
- [TASK-085 — Confirmação manual pelo WhatsApp](tasks/TASK-085.md) — `COMPLETED`.
  Depende de TASK-084 e TASK-069. Mostrar pendências e prazo na Agenda e reutilizar o atalho de envio manual pelo WhatsApp. O link individual deve respeitar o vencimento da reserva. Abrir a página do link só exibe os dados, e confirmar exige uma ação explícita. Validar idempotência, autorização, isolamento entre empresas e invalidação de links substituídos ou de horários alterados.
- [TASK-086 — Expiração e liberação de horários](tasks/TASK-086.md) — `COMPLETED`.
  Depende de TASK-085. Registrar a expiração no histórico, invalidar o link e devolver o horário à disponibilidade no vencimento, mesmo com atraso do Cron. Usar o agendador existente para consolidar expirações. Validar no PostgreSQL a concorrência entre confirmação, expiração e nova reserva, incluindo duas empresas e a preservação de reservas confirmadas.

Envio automático, código por WhatsApp, sinal e novos lembretes ficam fora desta primeira versão.

## Melhorias da revisão de escopo (2026-12-08)

Executar uma por vez, na ordem abaixo. A TASK-087 vem antes da TASK-080. As TASK-064 e TASK-065 (validação no sandbox da Stripe) e a validação operacional do [APPSEC](tasks/APPSEC-REMEDIATION.md) continuam nas suas tarefas e entram na prioridade 1, logo após a TASK-087.

### Prioridade 1 — bloqueios para produção

- [TASK-087 — Hospedagem de produção compatível com PostgreSQL](tasks/TASK-087.md) — `COMPLETED`.
  ADR-006 aceito: VPS da Hostinger no Brasil com Coolify e Docker.
- [TASK-080 — Configuração da VPS de produção com Coolify](tasks/TASK-080.md) — `IN_PROGRESS`.
  Servidor publicado em 2026-12-13 com HTTPS, banco, agendador, fila, backup diário local e volume de `storage/`. Faltam
  cópia externa e restauração do backup, SMTP e endurecimento do acesso.
- [TASK-088 — Suíte de testes completa sem estouro de memória](tasks/TASK-088.md) — `COMPLETED`.
- [TASK-089 — Integração contínua no GitHub](tasks/TASK-089.md) — `PENDING_VALIDATION`.
- [TASK-090 — Monitoramento do Cron e da fila](tasks/TASK-090.md) — `PENDING`.
- [TASK-091 — Rastreamento de erros em produção](tasks/TASK-091.md) — `PENDING`.

### Prioridade 2 — produto e UX

- [TASK-092 — Página inicial do produto](tasks/TASK-092.md) — `PENDING`.
- [TASK-093 — Cadastro self-service de empresa com período de teste](tasks/TASK-093.md) — `PENDING`.
- [TASK-094 — Cancelamento e reagendamento pelo cliente](tasks/TASK-094.md) — `PENDING`.
- [TASK-095 — Trilha de auditoria de operações críticas](tasks/TASK-095.md) — `PENDING`.
- [TASK-096 — Anonimização de clientes e exportação de dados do titular (LGPD)](tasks/TASK-096.md) — `PENDING`.
- [TASK-097 — Vários serviços no mesmo agendamento](tasks/TASK-097.md) — `PENDING`.
- [TASK-098 — Lembretes automáticos por WhatsApp](tasks/TASK-098.md) — `PENDING`.
- [TASK-099 — Área do cliente](tasks/TASK-099.md) — `PENDING`.

### Prioridade 3 — qualidade, desempenho e testes

- [TASK-100 — Modo estrito do Eloquent fora de produção](tasks/TASK-100.md) — `PENDING`.
- [TASK-101 — Testes diretos das Actions financeiras e de estoque](tasks/TASK-101.md) — `PENDING`.
- [TASK-102 — Limpeza periódica de dados técnicos](tasks/TASK-102.md) — `PENDING`.
- [TASK-103 — Agenda visual em grade](tasks/TASK-103.md) — `PENDING`.
- [TASK-104 — Fixar a versão do Node](tasks/TASK-104.md) — `PENDING`.
- [TASK-105 — Remover sobras do esqueleto Laravel](tasks/TASK-105.md) — `PENDING`.
- [TASK-106 — Alinhar a documentação do projeto](tasks/TASK-106.md) — `PENDING`.

## Concluídas recentemente

- FASE 03 (parcial): TASK-018, TASK-019, TASK-020, TASK-021, TASK-022, TASK-023, TASK-024.
- FASE 02 completa: TASK-009 … TASK-017.
- FASE 01 completa: TASK-001 … TASK-008.

> Atualizar este arquivo e `PROJECT_STATUS.md` ao concluir cada tarefa.
