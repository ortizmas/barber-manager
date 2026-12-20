# Changelog

Todas as mudanças relevantes deste projeto são registradas neste arquivo.

O formato segue, de forma simplificada, o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/).

## [Não lançado]

- Correção Stripe — O Checkout passa a enviar `allowed_payment_method_types` no lugar de `payment_method_types`, que a API `2026-11-18.endive` recusa com erro 400 ao criar a sessão. A cobrança continua restrita a cartão. Quando a Stripe recusa a primeira chamada de uma tentativa (400, 401 ou 403, exceto conflito de idempotência), a tentativa é descartada para a próxima usar outra chave de idempotência, e o erro da Stripe (status, tipo, parâmetro, mensagem e ID da requisição) vai para o log do Laravel.

- TASK-093 — Cadastro self-service em `/cadastro`: a barbearia informa nome, CNPJ, telefone opcional, nome e e-mail do responsável e nasce em período de teste (`TENANT_TRIAL_DAYS`). Reaproveita `OnboardTenant`, então o responsável recebe o convite por e-mail para confirmar o endereço e definir a senha. CNPJ ou e-mail já cadastrados recebem a mesma resposta de sucesso, sem criar nada. Envio limitado a 5 tentativas por IP a cada 10 minutos. A página só abre com `TENANT_SELF_SIGNUP_ENABLED=true` e teste maior que zero; desligada, responde 404. A página inicial ganha o botão de teste grátis quando o cadastro está ligado.

- TASK-092 — Página inicial do produto em `/`, com nome comercial vindo de `APP_NAME`, proposta, planos ativos (preço, limites e módulos) e acesso ao login do painel. A página padrão do Laravel foi removida.

- TASK-091 — Exceções de produção vão para o Sentry (plano gratuito) apenas com `APP_ENV=production`. Usuário e empresa seguem só por ID; corpo, query string, cabeçalhos, cookies, e-mails, telefones, CPF/CNPJ, tokens e valores de SQL são removidos antes do envio. Ver ADR-007.

- TASK-090 — Painel Master mostra a saúde da plataforma: alerta quando o agendador (Cron) fica mais de 5 minutos sem rodar e contagem de jobs com falha, sem exibir o conteúdo dos jobs. `queue:prune-failed` roda todo dia, com retenção em `QUEUE_FAILED_RETENTION_HOURS` (padrão 7 dias).

- TASK-089 — Integração contínua no GitHub Actions: Pint, build dos assets e suíte de testes no PostgreSQL 17 a cada push e pull request.

- Infraestrutura — `Dockerfile` de produção (PHP 8.5 FPM, Nginx, build em estágios, sem root) e `compose.yaml` para rodar no Mac a mesma imagem com PostgreSQL 17, agendador e fila. Passo a passo em `docs/DOCKER_LOCAL.md`. Desenvolvimento e testes continuam sem Docker.

- Documentação — ADR-006 define produção em VPS da Hostinger no Brasil com Coolify, aplicação em contêiner Docker e PostgreSQL 17. O guia de deploy passa a ser `docs/DEPLOY_VPS_COOLIFY.md`, o AGENTS.md admite Docker em produção e a TASK-080 descreve a configuração desse servidor.

- Painel da empresa ganha o menu Usuários. Proprietário e Gerente convidam, editam e desativam usuários da própria empresa, sem atribuir mais acesso do que possuem.

- Segurança — MFA do Master obrigatória apenas em produção. Nos demais ambientes cada conta ativa ou desativa o segundo fator na página de perfil.

- Segurança — perfil Master explícito, MFA no painel global, reautenticação no suporte, auditoria de ações assistidas e limites de reservas provisórias.

- Seletores pesquisáveis e filtros exibem opções ao abrir. No portal, até dez serviços aparecem após selecionar o profissional.

- Configuração de planos separa módulos bloqueados e limites de cadastro. A tentativa de abrir um módulo bloqueado exibe uma explicação, e o portal indisponível orienta o cliente a procurar a barbearia.

- Tema administrativo compartilhado com ações principais nos dashboards, indicadores alinhados e padrões de navegação, formulários e tabelas nos modos claro e escuro.

- TASK-086 — Reservas provisórias vencidas liberam o horário automaticamente. A Agenda mantém a reserva com estado Expirado e histórico auditável.

- TASK-085 — Agenda exibe prazos de confirmação e permite compartilhar pelo WhatsApp um link com validade limitada pelo prazo da reserva.

- TASK-084 — Prazo de confirmação configurável por empresa, exibido ao cliente depois da reserva pelo portal.

- Sidebar expandida dos painéis com hierarquia entre grupos e links, marcador da página atual e largura adaptada a telas estreitas.

- Master pode entrar no painel de uma empresa por até 30 minutos para suporte, com motivo obrigatório e histórico por empresa.

- Os módulos bloqueados do plano também são aplicados durante o teste quando a assinatura vinculada ainda não começou ou foi cancelada antes do início.

- Limites de cadastro do plano são aplicados durante o teste da empresa mesmo se a primeira assinatura foi cancelada antes do início.

- Master pode reativar assinaturas canceladas e ajustar o fim do teste na lista de assinaturas SaaS.

- Portal público com capa ilustrativa, seleção por cartões e serviços filtrados pelo profissional escolhido.

- Identidade Flexcod aplicada aos painéis, ao portal de agendamento e ao convite de acesso.

- Agenda — Cadastro de turnos em lote por dias da semana, semana específica ou mês específico.

- Painéis Master e da barbearia com visão geral, atalhos por permissão e navegação lateral reorganizada.

- TASK-079 — Backup PostgreSQL verificável e restauração transacional em banco isolado, com runbook de recuperação.

- TASK-078 — Agenda adaptada ao espaço do painel, rolagem localizada nos relatórios e contraste no menu da barbearia.

- TASK-077 — Proteção da suíte contra execução fora do PostgreSQL dedicado a testes.

- TASK-076 — Redução de consultas nos indicadores do Master e nos próximos atendimentos da barbearia.

- TASK-075 — Aviso de privacidade no portal, contato público por barbearia e redução dos dados de reserva mantidos em sessão.

- TASK-074 — Auditoria de segurança e endurecimento dos convites de proprietários, com consumo atômico e criptografia do token na fila.

- TASK-073 — Exportação CSV dos relatórios gerenciais e financeiros com filtros aplicados, autorização e auditoria da solicitação.

- TASK-072 — Relatório gerencial de agendamentos por período e unidade, com detalhamento por profissional ou serviço.

- TASK-071 — Dashboard da barbearia com resumo da agenda, próximos atendimentos e caixas abertos conforme as permissões do usuário.

- TASK-070 — Lembretes automáticos por e-mail, com autorização do cliente e revalidação do agendamento na fila.

- TASK-069 — Compartilhamento do link de confirmação pelo WhatsApp, com autorização no cadastro do cliente.

- TASK-068 — Avisos por e-mail para a equipe sobre reservas pelo portal e confirmações por link, com adesão individual e entrega por fila.

- TASK-067 — Notificações no painel da barbearia para reservas pelo portal e confirmações por link.

- TASK-066 — Controle de inadimplência por assinatura, prazo de tolerância e
  recuperação de acesso após confirmação do pagamento em produção.

- TASK-065 — Webhooks assinados do Stripe Checkout com registro idempotente e
  atualização do estado de pagamento.

- TASK-064 — Stripe Checkout para cobrança avulsa de assinaturas, com emissão, consulta,
  recuperação e expiração de links no painel Master.

- TASK-063 — Troca imediata ou programada de plano SaaS, com preço contratado,
  vigência e histórico auditável.

- Navegação lateral agrupada em abas recolhíveis nos painéis Master e da barbearia.

- TASK-062 — Expiração do período de teste, aviso no painel, liberação por assinatura
  vigente e histórico de ajustes no Master.

- TASK-061 — Controles de módulos e limites de unidades, profissionais e usuários
  definidos pelo plano SaaS.

- TASK-060 — Assinaturas SaaS no painel Master, com vigência mensal ou anual, prevenção
  de sobreposição e cancelamento auditável.

- TASK-059 — Cadastro de planos SaaS no painel Master, com preço em BRL, periodicidade
  mensal ou anual e inativação.

- TASK-058 — Clube da barbearia com planos mensais, registro de mensalidades, renovação
  manual e consumo da franquia pela Agenda.

- TASK-057 — Cupons fixos e percentuais em atendimentos e vendas de produtos, com
  validade, limite de usos e histórico do valor bruto, desconto e valor recebido.

- TASK-056 — Programa de fidelidade por empresa, com crédito automático de pontos,
  saldo por cliente, registro de resgates e extrato.

- TASK-055 — Compras e vendas à vista com vários produtos, histórico e integração
  transacional ao estoque, financeiro e caixa.

- TASK-054 — Consulta de saldo atual por produto e unidade, com bloqueio de saídas acima
  do disponível inclusive em registros concorrentes.

- TASK-053 — Registro e histórico de entradas e saídas de produtos por unidade, com
  rastreabilidade e proteção contra envios duplicados.

- TASK-052 — Cadastro de fornecedores por empresa, com contatos, CNPJ numérico ou
  alfanumérico, busca e inativação.

- TASK-051 — Catálogo de produtos por empresa, com SKU único, preço de venda, busca e inativação.

- TASK-050 — Relatórios financeiros por período e unidade. Exibem receitas, despesas, saldo
  realizado por moeda, contas em aberto e vencidas, além de movimentações por categoria.

- TASK-049 — Quitação individual de comissões pelo painel, com despesa única, histórico
  e integração ao caixa em pagamentos em dinheiro.

- TASK-048 — Percentuais por profissional e geração automática de comissões em atendimentos
  recebidos, com histórico de configuração e cálculo.

- TASK-047 — Pagamento integral de atendimentos concluídos pela Agenda, com receita única
  vinculada e integração ao caixa para dinheiro.

- TASK-046 — Abertura e fechamento de caixa por unidade, com saldo esperado, valor contado
  e diferença registrados no histórico.

- TASK-045 — Contas a pagar e receber com vencimento, cancelamento auditável e baixa integral
  vinculada a um único lançamento financeiro.

- TASK-044 — Registro de receitas e despesas realizadas por unidade, com valor decimal,
  proteção contra duplicação de requisições e cancelamento auditável.

- TASK-043 — Cadastro de métodos de pagamento por empresa, com classificação por tipo, busca
  e filtros.

- TASK-042 — Categorias financeiras de receitas e despesas, com busca, filtros e unicidade
  por empresa e tipo.

- TASK-041 — Testes de concorrência da agenda com processos PHP e conexões independentes
  ao PostgreSQL, incluindo reservas, reagendamentos, cancelamentos e confirmações.

- TASK-040 — Confirmação de reservas pela agenda ou por link individual com prazo limitado,
  registro no histórico e invalidação após reagendamento.

- TASK-039 — Portal de agendamento por barbearia com ativação nas configurações da empresa,
  consulta de horários e reserva por visitantes.

- TASK-038 — Cancelamento com motivo e reagendamento na agenda, com histórico dos horários e
  preservação das condições acordadas.

- TASK-037 — Início e conclusão de atendimento e registro de ausência na agenda administrativa,
  com histórico de situação e identificação do operador.

- TASK-036 — Agenda administrativa diária e semanal, com filtros e criação de agendamentos
  a partir dos horários disponíveis.

- TASK-035 — A disponibilidade desconta agendamentos ocupantes. A gravação revalida a escolha
  e o PostgreSQL impede sobreposições para o mesmo profissional.

- TASK-034 — Modelo de agendamentos com período em UTC, estados, valor acordado e
  referências restritas à própria empresa pelo PostgreSQL.

- TASK-033 — Motor de disponibilidade por data, unidade e serviço, com profissional opcional.
  O cálculo considera duração, turnos ativos e bloqueios.

- TASK-032 — Bloqueios de horário por profissional, unidade ou ambos, com horário local no painel
  e persistência em UTC.

- TASK-031 — Horários de trabalho semanais por profissional e unidade no painel da barbearia,
  com validação de sobreposição de turnos ativos.

- TASK-030 — Seleção de serviços oferecidos no cadastro de profissionais, com vínculos restritos
  a registros da própria empresa.

- TASK-029 — Cadastro de serviços no painel da barbearia, com categoria, preço, duração e filtros
  por categoria e situação.

- TASK-028 — Cadastro de categorias de serviços no painel da barbearia, com busca, filtro por situação
  e unicidade de nome por empresa.

- TASK-027 — Cadastro de profissionais no painel da barbearia, com busca, filtro por situação,
  edição, inativação e reativação restritas à própria empresa.

- TASK-026 — Cadastro de clientes no painel da barbearia, com busca, filtro por situação, edição
  e inativação restritos à própria empresa.

- TASK-025 — Configurações da empresa no painel da barbearia, com edição de identificação,
  contatos, fuso, moeda e cores limitada à própria empresa e à permissão `settings.manage`.

### Adicionado — FASE 01 (Fundação e arquitetura)

- Instalação do Laravel Framework **13.44.1** (esqueleto `laravel/laravel` 13).
- Dependências: `filament/filament ^5.0`, `spatie/laravel-permission ^8.0`.
- Painel Filament `admin` (`/admin`) instalado.
- Configuração de banco **PostgreSQL 17** (`127.0.0.1:5432`; banco `barber_manager`, testes em
  `barber_manager_test`). Ver [ADR-005](./docs/decisions/ADR-005-postgresql.md).
- Ambiente de frontend: Vite 8 + Tailwind CSS 4 compilando com Node 22 (`.nvmrc`).
- Documentação inicial: `AGENTS.md`, `README.md`, `docs/` e ADRs.
- Design System: tokens da paleta (dourado/grafite) via Tailwind 4; cor primária do Filament.
- Localização pt-BR (`APP_LOCALE=pt_BR`) e nome `Barber Manager`.

### Adicionado — FASE 02 (Multi-tenancy e autenticação)

- Modelos `Tenant` e `Branch` com migrations e factories; unicidade de nome por tenant.
- Camada de tenancy: `TenantContext` (singleton), `TenantResolver`, `TenantScope` (global scope com
  falha segura `1 = 0`), trait `BelongsToTenant` e middleware `EnsureTenantContext` (alias `tenant`).
- Vínculos usuário ↔ empresa (`users.tenant_id`) e usuário ↔ unidade (pivot `branch_user`).
- Perfis e permissões (Spatie): enum `Role` (Master, Owner, Manager, Receptionist, Barber) e enum
  `Permission` (33 permissões), com `RolePermissionSeeder`.
- Autenticação do painel Master (`/admin`): login/logout via Filament e `User::canAccessPanel`
  restringindo o acesso a usuários master e ativos.
- Redefinição de senha habilitada no painel Master (`passwordReset`), com SMTP configurável.
- Comando `barber:master` para criar/atualizar o usuário Master da plataforma.
- 40 testes automatizados (isolamento multi-tenant com 2+ tenants, IDOR, autenticação e permissões).

### Adicionado — FASE 03 (Painéis administrativos)

- Painel Master (`/admin`) com o grupo de navegação **Plataforma**:
  - **Empresas** — CRUD de tenants (`TenantResource`), com contadores de unidades e usuários e
    suporte a soft delete/restauração.
  - **Usuários da plataforma** — somente usuários sem vínculo de empresa (`tenant_id` nulo).
  - **Usuários por empresa** — usuários com `tenant_id` definido e vínculo às unidades da empresa
    (pivot `branch_user`), com opções de unidades limitadas à empresa selecionada.
- Autorização no backend por policies: `TenantPolicy` (plataforma) e `UserPolicy` (plataforma e
  tenant, restrita ao próprio tenant quando aplicável).
- Dashboard Master com o widget `MasterStatsOverview` (empresas ativas, unidades, usuários da
  plataforma e usuários de empresas).
- Teste de regressão `MasterPanelSmokeTest` (renderização das páginas do painel e escopo por tenant).
- **Cadastro de empresas (TASK-020):** regras de negócio em Actions `CreateTenant`/`UpdateTenant`
  (`app/Actions/Tenants`), com defaults de status/timezone/moeda, `trial_ends_at` configurável
  (`config/tenant.php`) e slug único; validação de CNPJ (`Support\Documents\Cnpj` + `Rules\Cnpj`).
- **Onboarding de empresas (TASK-021):** Action `OnboardTenant` cria empresa, unidade principal e
  usuário proprietário (`role owner`) em transação e envia convite por e-mail
  (`TenantOwnerInvitation`) com rota assinada; página de aceite própria
  (`AcceptInvitationController` + `accept-invitation.blade.php`) para o proprietário definir a senha.
- **Cadastro de unidades (TASK-022):** CRUD de unidades (`Branch`) no painel Master, no grupo
  **Plataforma** (`Branches`), escopado por empresa. Regras de negócio nas Actions
  `CreateBranch`/`UpdateBranch` (`app/Actions/Branches` + `Concerns\NormalizesBranchData`), com a
  empresa sempre definida pelo chamador (nunca pelo payload), CNPJ validado/normalizado e nome único
  por empresa; autorização pelo `BranchPolicy` (master ou `branches.view`/`branches.manage`) e
  soft delete das unidades.
- **Painel da barbearia (TASK-023):** painel Filament `app` em `/painel/{tenant:slug}` com login,
  redefinição de senha e dashboard. `User` passa a implementar `HasTenants`
  (`canAccessTenant`/`getTenants`) e `canAccessPanel` libera o painel de empresa apenas para usuários
  de empresa ativos; a tenancy nativa do Filament é usada **apenas para rota/URL**, mantendo o
  isolamento de dados na camada própria do projeto (`EnsureTenantContext` na pilha de tenant do
  painel, também persistente para o Livewire).
- **Layout administrativo profissional (TASK-024):** tokens do design system extraídos para
  `resources/css/tokens.css` (fonte única, importada por `app.css` e pelo tema dos painéis) e novo
  tema Filament compartilhado `resources/css/filament/theme.css`, aplicado aos painéis `admin` e
  `app` via `viteTheme`. O tema traz **sidebar lateral esquerda escura** (`ink` `#111827`) com
  destaques dourados e superfície de conteúdo em `canvas`, além de fonte *Instrument Sans*, largura
  total (`Width::Full`) e sidebar recolhível no desktop.
- 107 testes automatizados no total.

### Corrigido — FASE 02

- Seeder de perfis/permissões (`RolePermissionSeeder`) falhava em banco vazio por cache obsoleto do
  Spatie (suprimido por `WithoutModelEvents`); corrigido com `forgetCachedPermissions()` explícito e
  coberto por teste de regressão (`DatabaseSeederTest`).

### Pendente de infraestrutura

- Definir provedor de produção compatível com **PostgreSQL** (a Hostinger Premium não oferece
  PostgreSQL). Ver detalhes em [docs/PROJECT_STATUS.md](./docs/PROJECT_STATUS.md).
