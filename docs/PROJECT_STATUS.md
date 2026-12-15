# PROJECT STATUS — Barber Manager

_Última atualização: 2026-12-14_

## Fase atual

**FASE 10 — Preparação para produção iniciada.** FASE 09 concluída. A FASE 08 aguarda validação do checkout e dos webhooks. Estoque e fidelização concluídos na FASE 07. Financeiro concluído na FASE 06. Agenda concluída na FASE 05. Cadastros operacionais concluídos na FASE 04. Na FASE 03, Painel Master (TASK-018), Dashboard Master
(TASK-019), cadastro de empresas (TASK-020), onboarding de empresas (TASK-021), cadastro de unidades
(TASK-022), painel da barbearia (TASK-023) e layout administrativo profissional (TASK-024) concluídos;
configurações da empresa (TASK-025) concluídas. Na FASE 04, os cadastros de clientes (TASK-026), profissionais (TASK-027), categorias de serviços (TASK-028) e serviços (TASK-029) estão concluídos. O vínculo entre profissionais e serviços (TASK-030), os horários de trabalho (TASK-031) e os bloqueios (TASK-032) também foram concluídos.

## Tarefa atual

[TASK-086 — Expiração e liberação de horários](tasks/TASK-086.md) — `COMPLETED`.

As tarefas 064 e 065 continuam aguardando validação no sandbox da Stripe.

Ajuste de navegação e layout concluído antes da TASK-080. Os dois painéis ganharam visão geral e atalhos por permissão. Os relatórios têm grupo próprio na barra lateral e o portal ativo pode ser aberto pelo menu de empresa.

A sidebar expandida dos dois painéis foi refinada com grupos mais discretos e um marcador lateral no item atual.

Identidade visual Flexcod aplicada aos painéis, ao portal e aos convites. Ver [design system](UI_DESIGN_SYSTEM.md).

Ajuste adicional antes da TASK-080: [acesso do Master em modo suporte](tasks/ADMIN-SUPPORT.md) — `COMPLETED`.

Ajuste adicional: [usuários no painel da empresa](tasks/COMPANY-USERS.md) — `COMPLETED`.

Confirmação de reservas pelo portal planejada nas [TASK-084 a TASK-086](TASKS.md#confirmação-de-reservas-pelo-portal). Implementação concluída e validada no PostgreSQL.

Revisão de UI/UX dos painéis documentada no [Design System](UI_DESIGN_SYSTEM.md#padrões-dos-painéis), com tema compartilhado, melhorias de navegação e ações principais nos dashboards.

A configuração de planos separa módulos e limites. Os painéis explicam bloqueios por plano, e o portal público mostra uma mensagem genérica de indisponibilidade.

Seletores pesquisáveis dos painéis e seus filtros exibem opções antes da busca. O portal mostra
até dez serviços do profissional antes de oferecer busca e expansão.

[Correções da auditoria de segurança](tasks/APPSEC-REMEDIATION.md) implementadas e validadas localmente, com validação operacional pendente. A preparação do ambiente publicado inclui a pré-verificação de segurança e a redação de logs descritas em [Infraestrutura](INFRASTRUCTURE.md).

Preparação da TASK-080: `Dockerfile` de produção e ambiente Docker local (`compose.yaml`) criados e validados no Mac. Ver [Docker local](DOCKER_LOCAL.md). Servidor publicado em 2026-12-13 em
`https://agenda.flexcodlabs.cloud`, com `security:check-production` sem falhas. Ver
[Deploy com Coolify](DEPLOY_COOLIFY.md). As pendências restantes estão na [TASK-080](tasks/TASK-080.md).

## Próximo passo

[TASK-087 — Hospedagem de produção compatível com PostgreSQL](tasks/TASK-087.md) — `COMPLETED`. O [ADR-006](decisions/ADR-006-hosting.md) foi aceito: VPS da Hostinger no Brasil com Coolify e Docker. A configuração do servidor segue na [TASK-080](tasks/TASK-080.md). A revisão de escopo de 2026-12-08 gerou as TASK-087 a TASK-106, listadas em ordem de execução em [TASKS.md](TASKS.md#melhorias-da-revisão-de-escopo-2026-12-08).

[TASK-088 — Suíte de testes completa sem estouro de memória](tasks/TASK-088.md) — `COMPLETED`. `php artisan test` roda inteiro sem `-d memory_limit`; o vazamento do Livewire entre testes foi corrigido. Próxima: [TASK-089](tasks/TASK-089.md).

[TASK-089 — Integração contínua no GitHub](tasks/TASK-089.md) — `COMPLETED`. O workflow `.github/workflows/ci.yml` roda Pint, build e a suíte de testes no PostgreSQL 17 a cada push e pull request. O workflow passou na `main` em 2026-12-13. Próxima: [TASK-090](tasks/TASK-090.md).

[TASK-090 — Monitoramento do Cron e da fila](tasks/TASK-090.md) — `COMPLETED`. O Painel Master mostra o bloco Saúde da plataforma, com alerta quando o agendador fica mais de 5 minutos sem rodar e a contagem de jobs com falha. `queue:prune-failed` entrou na agenda. Conferido em produção em 2026-12-13. Próxima: [TASK-091](tasks/TASK-091.md).

[TASK-091 — Rastreamento de erros em produção](tasks/TASK-091.md) — `COMPLETED`. Exceções de produção vão para o Sentry (plano gratuito, região UE) apenas com usuário e empresa por ID, conforme o [ADR-007](decisions/ADR-007-error-tracking.md). Validado em produção em 2026-12-14.

[TASK-092 — Página inicial do produto](tasks/TASK-092.md) — `COMPLETED`. A rota `/` mostra o nome comercial configurado, a proposta, os planos ativos e o acesso ao login do painel. A página padrão do Laravel foi removida. Próxima: [TASK-093](tasks/TASK-093.md).

[TASK-093 — Cadastro self-service de empresa com período de teste](tasks/TASK-093.md) — `COMPLETED`. A barbearia se cadastra em `/cadastro`, confirma o e-mail pelo convite e entra no painel em teste. A chave `TENANT_SELF_SIGNUP_ENABLED` vem desligada; ligar em produção só depois do SMTP da [TASK-080](tasks/TASK-080.md). Próxima: [TASK-094](tasks/TASK-094.md).

## Tarefas concluídas

- TASK-001 — Diagnóstico do ambiente.
- TASK-002 — Laravel 13.44.1 instalado e configurado.
- TASK-003 — Banco PostgreSQL 17 configurado; migrations base executadas.
- TASK-004 — Filament 5 e Spatie Laravel Permission 8 instalados (PHPUnit 12 e Pint já inclusos no esqueleto).
- TASK-005 — Painel Filament `admin` (`/admin`) configurado.
- TASK-006 — Estrutura modular definida (diretórios criados por módulo, sem diretórios vazios).
- TASK-007 — Design System: tokens da paleta (Tailwind 4) + cor primária do Filament.
- TASK-008 — Documentação inicial (`AGENTS.md`, `README.md`, `CHANGELOG.md`, `docs/`, ADRs).
- TASK-009 — Modelagem de tenants (`Tenant`, migration, factory, estado de trial).
- TASK-010 — Modelagem de unidades (`Branch`, `BelongsToTenant`, unicidade por tenant).
- TASK-011 — `TenantContext` (singleton com `set/get/id/has/forget/run`).
- TASK-012 — `TenantResolver` e middleware `EnsureTenantContext` (alias `tenant`).
- TASK-013 — `TenantScope` (global scope) e falha segura sem contexto de tenant.
- TASK-014 — Autenticação: login/logout do painel Master; acesso restrito a usuário master ativo.
- TASK-015 — Perfis e permissões: 5 perfis e 33 permissões (Spatie); `RolePermissionSeeder`.
- TASK-016 — Vínculos usuário ↔ empresa (`users.tenant_id`) e usuário ↔ unidade (pivot `branch_user`).
- TASK-017 — Testes de isolamento multi-tenant (2+ tenants, IDOR cross-tenant, falha segura).
- TASK-018 — Painel Master: grupo de navegação **Plataforma** com **Empresas** (`TenantResource`),
  **Usuários da plataforma** (`tenant_id` nulo) e **Usuários por empresa** (`tenant_id` definido, com
  vínculo a unidades via pivot `branch_user`); policies `TenantPolicy` e `UserPolicy`.
- TASK-019 — Dashboard Master: widget `MasterStatsOverview` com métricas da plataforma
  (empresas, unidades, usuários da plataforma e usuários de empresas).
- TASK-020 — Cadastro de empresas: regras em **Actions** `CreateTenant`/`UpdateTenant`
  (`app/Actions/Tenants`), com defaults de status/timezone/moeda, `trial_ends_at` configurável via
  `config/tenant.php` e geração de **slug único**. Validação de **CNPJ** em
  `Support\Documents\Cnpj` + `Rules\Cnpj`; o formulário do painel (`TenantForm`) permanece apenas
  como camada de apresentação e delega às Actions.
- TASK-021 — Onboarding de empresas: Action `OnboardTenant` cria, em **transação única**, a empresa,
  a **unidade principal** e o **usuário proprietário** (`role owner`, senha aleatória, `is_active`),
  e envia **convite por e-mail** (`TenantOwnerInvitation`) após o commit, com link assinado de
  expiração configurável e **página de aceite própria** (`AcceptInvitationController` +
  `accept-invitation.blade.php`) para o proprietário definir a senha.
- TASK-022 — Cadastro de unidades: CRUD de unidades (`Branch`) no painel **Master**, no grupo
  `Plataforma` (`Branches`), escopado por empresa. Regras de negócio nas **Actions** `CreateBranch`/
  `UpdateBranch` (`app/Actions/Branches`, com `Concerns\NormalizesBranchData`): a empresa é sempre
  definida pelo chamador (nunca pelo payload), o CNPJ é validado/normalizado
  (`Support\Documents\Cnpj`) e o nome é **único por empresa** (inclui soft deletes). Autorização pelo
  `BranchPolicy` (master ou `branches.view`/`branches.manage`, restrito ao próprio tenant); unidades
  são **soft deleted** (sem exclusão física).
- TASK-023 — Painel da barbearia: painel Filament `app` em `/painel/{tenant:slug}`
  (`AppPanelProvider`), com login, redefinição de senha e dashboard. O `User` passou a implementar
  `Filament\Models\Contracts\HasTenants` (`canAccessTenant`/`getTenants`) e `canAccessPanel` libera o
  painel `app` somente para usuários de empresa **ativos**. A tenancy nativa do Filament é usada
  **apenas para rota/URL**; o isolamento de dados continua no projeto (`TenantContext`/`TenantScope`),
  ativado na pilha de tenant do painel pelo `EnsureTenantContext` (também persistente para Livewire).
- TASK-024 — Layout administrativo profissional: o design system passou a ter **fonte única** em
  `resources/css/tokens.css` (importado por `app.css` e pelo tema dos painéis). Foi criado o **tema
  Filament compartilhado** `resources/css/filament/theme.css` — importa o tema base do Filament 5 +
  os tokens e aplica **sidebar lateral esquerda escura** (`ink` `#111827`) com destaques dourados,
  superfície de conteúdo em `canvas` — registrado via `viteTheme` nos painéis `admin` (Master) e
  `app` (barbearia), com fonte *Instrument Sans*, `Width::Full` e sidebar recolhível no desktop.
- TASK-025 — Configurações da empresa (`COMPLETED`): perfil da própria empresa no painel da barbearia,
  com edição de identificação, contatos, fuso, moeda e cores via `UpdateTenant`. A policy
  exige `settings.manage` e vínculo ativo. Ver [especificação e validações](tasks/TASK-025.md).
- TASK-026 — Cadastro de clientes (`COMPLETED`): listagem, busca, cadastro, edição e inativação
  no painel da barbearia, com escopo de empresa também nas atualizações Livewire.
  Ver [especificação e validações](tasks/TASK-026.md).

- TASK-027 — Cadastro de profissionais com busca, filtro, edição e controle de situação,
  autorizado por `professionals.view` e `professionals.manage` e isolado por empresa.

- TASK-028 — Categorias de serviços no painel da barbearia, com descrição opcional, busca, situação
  e unicidade de nome no PostgreSQL por empresa. Acesso via `services.view` e `services.manage`.

- TASK-029 — Serviços no painel da barbearia, com categoria obrigatória, preço decimal, duração,
  busca e filtros. A chave estrangeira composta preserva o vínculo dentro da mesma empresa.

- TASK-030 — Seleção de serviços oferecidos no cadastro de profissionais, com sincronização
  transacional e vínculo restrito a registros da própria empresa.

- TASK-031 — Turnos semanais por profissional e unidade, no fuso da empresa, com permissões
  próprias e prevenção transacional de sobreposição entre turnos ativos.

- TASK-032 — Bloqueios por profissional, unidade ou ambos, com período armazenado em UTC e
  apresentação no fuso da empresa. Referências protegidas por chaves compostas.

- TASK-033 — Consulta de disponibilidade por unidade, serviço e data local, com profissional
  opcional, grade de 15 minutos, duração do serviço e bloqueios ativos.

- TASK-034 — Persistência de agendamentos em UTC, com estados, preço e moeda acordados,
  referências protegidas por chaves compostas e policy de agendamentos.

- TASK-035 — A disponibilidade considera agendamentos ocupantes. A Action revalida o horário
  e uma constraint de exclusão no PostgreSQL impede sobreposição por profissional.

- TASK-036 — Agenda no painel da barbearia com visões diária e semanal, filtros, paginação
  e criação de agendamentos via motor de disponibilidade e Action de reserva.

- TASK-037 — Início e conclusão de atendimento e registro de ausência na agenda, com
  validação da transição e histórico gravado na mesma transação.

- TASK-038 — Cancelamento com motivo e reagendamento na agenda, com revalidação do horário,
  histórico transacional e preservação das condições acordadas.

- TASK-039 — Portal por slug, com ativação por empresa, consulta pública de horários e reserva
  sem conta. Rotas protegidas por rate limiting, CSRF e revalidação da reserva.

- TASK-040 — Confirmação manual e por link, com auditoria, prazo de expiração e invalidação
  após reagendamento. O banco armazena apenas o hash do token.

- TASK-041 — Cinco cenários de concorrência com processos PHP independentes e verificação
  de bloqueios reais no PostgreSQL.

- TASK-042 — Cadastro de categorias financeiras de receitas e despesas com unicidade por tipo
  e empresa, protegido pelas permissões de financeiro.

- TASK-043 — Métodos de pagamento com sete tipos, filtros e unicidade de nome por empresa,
  protegidos pelas permissões de financeiro.

- TASK-044 — Receitas e despesas realizadas por unidade, com valor decimal, vínculo por tipo de
  categoria, idempotência e cancelamento auditável.

- TASK-045 — Contas a pagar e receber com vencimento, cancelamento auditável e baixa integral
  atômica vinculada a um lançamento realizado.

- TASK-046 — Abertura e fechamento de caixa por unidade, vínculo de lançamentos em dinheiro
  e conferência auditável de saldo esperado, contado e diferença.

- TASK-047 — Pagamento de atendimento concluído na Agenda, registrado como receita única
  com valor acordado e vínculo ao caixa em recebimentos em dinheiro.

- TASK-048 — Comissões por profissional, geradas na transação de recebimento, com percentual
  histórico, arredondamento decimal e acesso restrito ao extrato financeiro.

- TASK-049 — Pagamento de comissões com despesa única vinculada, valor e moeda preservados
  e integração ao caixa para dinheiro.

- TASK-050 — Relatórios financeiros por período e unidade, com totais por moeda, contas
  em aberto e vencidas e detalhamento paginado por categoria.

- TASK-051 — Cadastro de produtos com SKU único por tenant, preço de venda decimal,
  busca por nome/SKU, edição e inativação. Migration aplicada no banco local.

- TASK-052 — Cadastro de fornecedores com contatos opcionais, CNPJ numérico ou alfanumérico,
  busca, edição e inativação. Migration aplicada no banco local.

- TASK-053 — Registro e histórico de entradas e saídas por produto e unidade, com auditoria,
  referências isoladas por empresa e proteção contra duplicação. Migration aplicada no banco local.

- TASK-054 — Consulta de saldo por produto e unidade e bloqueio de saídas acima do disponível,
  inclusive em requisições concorrentes. O histórico existente é a fonte de saldo.

- TASK-055 — Compras e vendas à vista com vários produtos, histórico e integração
  transacional ao estoque, financeiro e caixa. Migration aplicada no banco local.

- TASK-056 — Programa de pontos por empresa, com créditos em atendimentos pagos e
  vendas identificadas, resgates e extrato. Migration aplicada no banco local.

- TASK-057 — Cupons fixos e percentuais em atendimentos e vendas, com validade,
  limite de usos e histórico do desconto. Migration aplicada no banco local.

- TASK-058 — Clube mensal com configuração de planos, mensalidades, renovação manual e uso
  de atendimentos incluídos pela Agenda. Migration aplicada no banco local.

- TASK-059 — Catálogo global de planos comerciais no painel Master, com periodicidade
  mensal ou anual, preço em BRL e inativação. Migration aplicada no banco local.

- TASK-060 — Assinaturas SaaS com preço contratado preservado, vigência programável,
  exclusão de sobreposições e cancelamento auditável. Migration aplicada no banco local.

- TASK-061 — Acesso por plano ao portal, relatórios financeiros, estoque e fidelidade,
  com limites transacionais de unidades, profissionais e usuários. Migration aplicada no banco local.

- TASK-062 — Expiração do teste por requisição, aviso no painel, desbloqueio por assinatura
  vigente e ajuste auditável do prazo pelo Master. Migration aplicada no banco local.

- Ajuste de navegação — Abas recolhíveis na barra lateral dos painéis Master e da barbearia.

- TASK-063 — Troca de plano SaaS imediata ou no vencimento, com nova vigência, termos
  preservados e histórico auditável. Migration aplicada no banco local.

- TASK-066 — Controle de inadimplência com ativação pelo Master, prazo no fuso da
  empresa e liberação automática após quitação da vigência. Migration aplicada no banco local.

- TASK-067 — Sino de notificações no painel da barbearia para reservas públicas e confirmações por link, com leitura por destinatário e empresa. Migration aplicada no banco local.

- TASK-068 — Avisos por e-mail para a equipe, com adesão individual, processamento em fila e revalidação de permissão e empresa no envio. Migration aplicada no banco local.

- TASK-069 — Compartilhamento manual do link de confirmação pelo WhatsApp, com autorização vinculada ao telefone. Migration aplicada no banco local.

- TASK-070 — Lembretes automáticos por e-mail para clientes que autorizaram o contato, com revalidação na fila de banco. Migration aplicada no PostgreSQL local.

- TASK-071 — Dashboard operacional com resumo local da Agenda, próximos atendimentos e caixas abertos, conforme a permissão de cada módulo. Índice aplicado no PostgreSQL local.

- TASK-072 — Relatório gerencial de agendamentos por período e unidade, com totais e detalhamento por profissional ou serviço.

- TASK-073 — Downloads CSV dos relatórios com verificação de autorização, filtros e auditoria. Migration aplicada no PostgreSQL local.

- TASK-074 — Auditoria local de segurança e reforço nos convites. A verificação externa fica para a validação do ambiente publicado.

- TASK-075 — Revisão técnica de LGPD, aviso de privacidade e endereço público no portal. Matriz de retenção, bases legais e procedimento do titular aguardam aprovação para publicação.

- TASK-076 — Consultas de contagem do Master reduzidas de 5 para 3 e lista operacional de 5 para 1, medidas no PostgreSQL local.

- TASK-077 — Suíte completa aprovada em ordem padrão e aleatória. Banco fora do padrão de testes recusado antes das migrations.

- TASK-078 — Layout da Agenda e dos relatórios ajustado e validado em 42 combinações de tela e largura no Chrome headless.

- TASK-079 — Backup PostgreSQL com SHA-256 e ensaio de restauração em banco isolado. A configuração de Cron, retenção e cópia externa permanece para a infraestrutura publicada.

## Notas de segurança (FASE 02)

- O painel **Master** (`/admin`) é acessível apenas por usuários da plataforma (`tenant_id` nulo) e ativos
  (`User::canAccessPanel`); usuários de empresa recebem **403** no painel Master.
- Usuário inativo é bloqueado tanto no painel (403) quanto no middleware de tenant.
- Sem contexto de tenant válido, consultas a modelos com `BelongsToTenant` **não retornam linhas**
  (`1 = 0`) e a criação falha (`TenantNotResolvedException`).
- Middleware `EnsureTenantContext` impede IDOR cross-tenant (usuário de empresa só acessa o próprio tenant).
- **Redefinição de senha** habilitada no painel Master (`passwordReset`); o envio exige SMTP
  configurado no ambiente (Mailgun em desenvolvimento).
- Usuário Master criado via `php artisan barber:master {email}` (`tenant_id` nulo + role `master`).

## Notas de segurança (FASE 03)

- Os recursos do painel Master são autorizados no **backend** por policies: `TenantPolicy` (exige
  `isMaster()` + permissão `tenants.manage`) e `UserPolicy` (master, ou usuário de empresa com
  `users.manage`, sempre restrito ao próprio tenant). Ocultar a navegação não é controle de acesso.
- Usuários **não** são excluídos: são desativados (`is_active`), preservando a auditoria — por isso
  `UserPolicy` não concede `delete`.
- No painel Master não há contexto de tenant; contagens sobre modelos com `BelongsToTenant`
  (unidades) usam `withoutGlobalScope(TenantScope::class)` para não colapsarem em `1 = 0`.
- As opções de unidades no formulário de **Usuários por empresa** são limitadas à empresa
  selecionada (vínculo validado no backend, não no frontend).
- **Convite do proprietário (TASK-021):** o convite usa **rota assinada** (`signed`, expira conforme
  `tenant.invitation.expires_days`) combinada com o **token do password broker** do Laravel; a página
  de aceite aceita apenas usuário **não-master** com `role owner` e token válido (caso contrário, 403).
  A senha do convite é aleatória e nunca trafega por e-mail — o proprietário define a sua própria
  senha no aceite (`Password::min(8)` + confirmação), e o token é invalidado após o uso.
- A notificação de convite é disparada **fora da transação** do onboarding: se a criação de
  empresa/unidade/proprietário falhar, nenhum e-mail é enviado (coberto por teste).
- **Unidades (TASK-022):** a empresa da unidade nunca vem do payload do formulário — a página resolve
  a empresa selecionada e a passa explicitamente à Action; o `tenant_id` enviado no payload é
  ignorado. O nome é único por empresa (validação de formulário, guarda na Action e constraint do
  banco). Unidades são **soft deleted**, preservando o histórico.
- **Painel da barbearia (TASK-023):** o painel `app` (`/painel/{tenant:slug}`) só é acessível pelo
  usuário **de empresa ativo**; o `HasTenants` limita o usuário à sua própria empresa ativa, de modo
  que acessar outra empresa (ou empresa inativa) resulta em **404**, e o usuário master recebe
  **403**. O isolamento de dados permanece na camada própria do projeto, ativada pelo
  `EnsureTenantContext` dentro da pilha de tenant do painel (e como middleware persistente do
  Livewire), sem depender do Filament.

## Problemas conhecidos

- Nenhum defeito conhecido no escopo implementado até o momento.

## Decisões técnicas

- ADR-001 — Arquitetura: monólito modular multi-tenant.
- ADR-002 — Multi-tenancy por `tenant_id` (single database), sem Stancl Tenancy.
- ADR-003 — Banco MySQL 8 (substituída por ADR-005).
- ADR-004 — Princípios de deploy sem serviços permanentes (provedor substituído pelo ADR-006).
- ADR-005 — Banco PostgreSQL 17 (dev e produção); testes críticos em PostgreSQL (não apenas SQLite).
- ADR-006 — Produção em VPS no Brasil com Coolify e Docker (aceito em 2026-12-09).
- Framework de testes: **PHPUnit 12** (já incluso no esqueleto; sem custo/dependência extra).

## Dependências

- PHP 8.3+ (ambiente: 8.5) · Composer 2 · Node 22 (`.nvmrc`) · PostgreSQL 17.
- Pacotes principais: `laravel/framework ^13.17`, `filament/filament ^5.0`, `spatie/laravel-permission ^8.0`.

## Pendências de infraestrutura

1. Concluir a [TASK-080](tasks/TASK-080.md): servidor no ar desde 2026-12-13; faltam cópia
   externa e restauração do backup, SMTP e endurecimento do acesso.
2. Definir e-mail (SMTP) e credenciais de integrações (WhatsApp, gateway) quando aplicável.

Detalhes em [INFRASTRUCTURE.md](INFRASTRUCTURE.md).

## Resultados de testes

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-02 | Paleta Flexcod, Chrome headless | **15 combinações — PASS** |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **346 testes e 2481 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | Navegação dos painéis e permissões | **26 testes e 156 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **343 testes e 2456 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | Chrome headless, dois painéis entre 320 e 1440 px | **10 combinações — PASS**, menu móvel validado |
| 2026-12-02 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-02 | Ensaio de backup e restauração em instância temporária | **PASS** (PostgreSQL 17rc1, 51 migrations e 2 tenants fictícios) |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **342 testes e 2439 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `bash -n scripts/postgres-backup`, `./vendor/bin/pint --dirty` e `git diff --check` | **PASS** |
| 2026-12-02 | Chrome headless, 7 telas entre 320 e 1920 px | **42 combinações — PASS** |
| 2026-12-02 | Testes de tema, portal, agenda, relatórios e webhook | **46 testes e 479 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **342 testes e 2439 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **342 testes e 2439 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | Suíte em ordem aleatória (`--random-order-seed=77076`) | **342 testes e 2439 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | Proteção de banco fora do padrão de testes | **Recusa esperada antes das migrations** |
| 2026-12-02 | `composer check-platform-reqs`, `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-02 | Testes dos dashboards, contexto e lembretes | **14 testes e 79 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **342 testes e 2439 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-02 | Testes de portal, configurações, clientes, lembretes e tenants | **32 testes e 271 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `php artisan test -d memory_limit=256M` | **342 testes e 2436 asserções — PASS** (PostgreSQL) |
| 2026-12-02 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de convites, tenancy, webhooks, portal e relatórios | **66 testes e 476 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **341 testes e 2420 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `composer audit --locked`, `npm audit` e `composer check-platform-reqs --no-dev` | **PASS** |
| 2026-12-01 | `./vendor/bin/pint --dirty` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de relatórios, exportações e acesso ao plano | **13 testes e 144 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **339 testes e 2403 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de relatório gerencial, financeiro, dashboard e acesso ao plano | **13 testes e 137 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **337 testes e 2363 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes do dashboard, painel, trial, agenda e caixa | **32 testes e 230 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **334 testes e 2331 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de lembretes, clientes, confirmação, agenda e portal | **38 testes e 409 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **332 testes e 2298 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan schedule:list`, `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de clientes, confirmação, agenda e portal | **35 testes e 377 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **329 testes e 2266 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de e-mail, portal, confirmação e agenda | **30 testes e 328 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **327 testes e 2243 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | `php artisan test -d memory_limit=256M --filter='PublicBookingTest\|AppointmentConfirmationTest'` | **15 testes e 189 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **325 testes e 2222 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de inadimplência, checkout, webhook e acesso | **26 testes, 218 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **324 testes, 2198 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes do webhook Stripe e checkout | **10 testes, 91 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **320 testes e 2168 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes do checkout Stripe e assinaturas com HTTP simulado | **14 testes, 130 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **316 testes e 2124 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de troca de plano, assinaturas e acesso | **16 testes, 145 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **310 testes e 2077 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de navegação e acesso aos painéis | **23 testes, 102 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **306 testes e 2042 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | Testes de período de teste, empresas e onboarding | **22 testes e 99 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **303 testes e 2012 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de acesso por plano, cadastros e assinaturas | **20 testes, 199 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **299 testes e 1985 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de assinaturas, planos e painel Master | **9 testes, 92 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **295 testes e 1950 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de planos SaaS e painel Master | **5 testes, 44 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **291 testes e 1902 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de clube, Agenda e pagamentos | **23 testes, 209 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **288 testes e 1867 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-12-01 | Testes de cupons, pagamentos e vendas | **16 testes, 147 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `php artisan test -d memory_limit=256M` | **284 testes e 1812 asserções — PASS** (PostgreSQL) |
| 2026-12-01 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | Testes de fidelidade, pagamentos e compras e vendas | **14 testes, 137 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test -d memory_limit=256M` | **278 testes e 1762 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | `php artisan test --filter=InventoryOrderPanelTest` | **5 testes, 69 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test -d memory_limit=256M` | **274 testes e 1722 asserções — PASS** (PostgreSQL). A primeira execução atingiu 128 MB. |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | Testes de saldo, movimentações e concorrência | **8 testes, 97 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **269 testes e 1653 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | `php artisan test --filter=StockMovementPanelTest` | **4 testes, 59 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **265 testes e 1615 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | Testes de fornecedores, CNPJ e clientes | **15 testes, 93 asserções — PASS** |
| 2026-11-29 | `php artisan test` | **261 testes e 1556 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | `php artisan test --filter=ProductPanelTest` | **4 testes, 48 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **257 testes, 1511 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | `php artisan test --filter=FinancialReportPanelTest` | **4 testes, 37 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **253 testes, 1463 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` | **PASS** |
| 2026-11-29 | Testes de pagamento de comissões e regressões financeiras | **18 testes, 113 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **249 testes, 1426 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de comissões, pagamentos e concorrência | **15 testes, 82 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **245 testes, 1398 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de pagamentos, agenda, caixa e financeiro | **32 testes, 256 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **240 testes, 1373 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de caixa, lançamentos e contas | **14 testes, 110 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **235 testes, 1345 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de contas, lançamentos e categorias | **16 testes, 140 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **231 testes, 1313 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de lançamentos, categorias financeiras e métodos de pagamento | **18 testes, 165 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **226 testes, 1275 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de métodos de pagamento e categorias | **19 testes, 185 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **221 testes, 1235 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de categorias financeiras e de serviços | **12 testes, 122 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **214 testes, 1172 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --group=concurrency` | **3 execuções, 5 testes e 29 asserções por execução — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **208 testes, 1110 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de confirmação, agenda, transições e portal público | **32 testes, 309 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **203 testes, 1081 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes do portal, configurações, conflitos e disponibilidade | **28 testes, 189 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **197 testes, 1025 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de agenda, disponibilidade, conflitos e estados de atendimento | **33 testes, 196 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **188 testes, 909 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de `ChangeAppointmentStatusTest` e `AppointmentCalendarTest` | **13 testes, 105 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **183 testes, 870 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=AppointmentCalendarTest` | **6 testes, 55 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **176 testes, 820 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de `AppointmentConflictTest`, `AppointmentTest` e `FindAvailableSlotsTest` | **20 testes, 97 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **170 testes, 765 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=AppointmentTest` | **5 testes, 45 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **164 testes, 734 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | Testes de `FindAvailableSlotsTest` e `ScheduleBlockPanelTest` | **15 testes, 73 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **159 testes, 689 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=ScheduleBlockPanelTest` | **6 testes, 52 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **150 testes, 668 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=WorkSchedulePanelTest` | **6 testes, 47 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **144 testes, 616 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=ProfessionalPanelTest` | **9 testes, 81 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **138 testes, 569 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=ServicePanelTest` | **8 testes, 61 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **134 testes, 531 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=ServiceCategoryPanelTest` | **6 testes, 60 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **126 testes, 470 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter='ProfessionalPanelTest\|CustomerPanelTest'` | **9 testes, 75 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **120 testes, 410 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=CustomerPanelTest` | **4 testes, 32 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **115 testes, 367 asserções — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test --filter=CompanySettingsTest` | **4 testes, 21 assertions — PASS** (PostgreSQL) |
| 2026-11-29 | `php artisan test` | **111 testes, 335 assertions — PASS** (PostgreSQL) |
| 2026-11-30 | `php artisan test` | **107 testes, 314 assertions — PASS** (FASE 03: TASK-018…TASK-024, PostgreSQL) |
| 2026-11-30 | `vendor/bin/pint --test` | **Pint PASS** (107 arquivos) |
| 2026-11-30 | `npm run build` | Vite 8 build OK — tema dos painéis `theme--83Iuf_z.css` (714 kB / 72,7 kB gzip) |
| 2026-11-30 | `php artisan test` | **101 testes, 295 assertions — PASS** (FASE 03: TASK-018…TASK-023, PostgreSQL) |
| 2026-11-30 | `vendor/bin/pint --dirty` | **Pint PASS** (17 arquivos) |
| 2026-11-29 | `php artisan test` | **73 testes, 227 assertions — PASS** (FASE 03: TASK-018…TASK-021, PostgreSQL) |
| 2026-11-29 | `vendor/bin/pint app database tests config routes` | **Pint PASS** (88 arquivos) |
| 2026-11-29 | `php artisan test` | **42 testes, 134 assertions — PASS** (FASE 03, PostgreSQL) |
| 2026-11-29 | `vendor/bin/pint` | **Pint PASS** (61 arquivos) |
| 2026-11-29 | `php artisan test` | **40 testes, 125 assertions — PASS** (FASE 02, PostgreSQL) |
| 2026-11-29 | `vendor/bin/pint --test` | **Pint PASS** (37 arquivos) |
| 2026-11-29 | `npm run build` | Vite 8 build OK (assets gerados) |
| 2026-11-29 | `php artisan migrate` | Migrations base OK em PostgreSQL 17 |
