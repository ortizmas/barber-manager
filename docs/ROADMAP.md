# ROADMAP — Barber Manager

Fases e tarefas. Marcadores: `[x]` concluída · `[~]` em andamento · `[ ]` pendente.

## FASE 01 — Fundação e arquitetura

- [x] TASK-001 — Diagnóstico do ambiente
- [x] TASK-002 — Instalação e configuração do Laravel 13
- [x] TASK-003 — Configuração do banco de dados (PostgreSQL)
- [x] TASK-004 — Instalação das dependências (Filament, Spatie Permission; PHPUnit/Pint já inclusos)
- [x] TASK-005 — Configuração do Filament (painel `admin`)
- [x] TASK-006 — Estrutura modular do projeto (definida; diretórios criados por módulo)
- [x] TASK-007 — Design System (tokens e paleta; componentes evoluem por fase)
- [x] TASK-008 — Documentação arquitetural inicial

## FASE 02 — Multi-tenancy e autenticação

- [x] TASK-009 — Modelagem de tenants
- [x] TASK-010 — Modelagem de unidades (branches)
- [x] TASK-011 — TenantContext
- [x] TASK-012 — TenantResolver e middleware
- [x] TASK-013 — TenantScope e proteção de dados
- [x] TASK-014 — Autenticação
- [x] TASK-015 — Perfis e permissões
- [x] TASK-016 — Vínculos entre usuários, empresas e unidades
- [x] TASK-017 — Testes de isolamento multi-tenant

## FASE 03 — Painéis administrativos

- [x] TASK-018 — Painel Master (gestão de empresas, usuários da plataforma e usuários por empresa)
- [x] TASK-019 — Dashboard Master
- [x] TASK-020 — Cadastro de empresas
- [x] TASK-021 — Onboarding de empresas
- [x] TASK-022 — Cadastro de unidades
- [x] TASK-023 — Painel da barbearia
- [x] TASK-024 — Layout administrativo profissional
- [ ] TASK-025 — Configurações da empresa

## FASE 04 — Cadastros operacionais

- [x] TASK-026 — Cadastro de clientes
- [x] TASK-027 — Cadastro de profissionais
- [x] TASK-028 — Cadastro de categorias de serviços
- [x] TASK-029 — Cadastro de serviços
- [x] TASK-030 — Relacionamento entre profissionais e serviços
- [x] TASK-031 — Horários de trabalho
- [x] TASK-032 — Bloqueios e indisponibilidades

## FASE 05 — Agenda

- [x] TASK-033 — Motor de disponibilidade
- [x] TASK-034 — Modelagem de agendamentos
- [x] TASK-035 — Prevenção de conflitos
- [x] TASK-036 — Calendário administrativo
- [x] TASK-037 — Fluxo de atendimento
- [x] TASK-038 — Cancelamento e reagendamento
- [x] TASK-039 — Portal público
- [x] TASK-040 — Confirmação de agendamentos
- [x] TASK-041 — Testes de concorrência

## FASE 06 — Financeiro

- [x] TASK-042 — Categorias financeiras
- [x] TASK-043 — Métodos de pagamento
- [x] TASK-044 — Receitas e despesas
- [x] TASK-045 — Contas a pagar e receber
- [x] TASK-046 — Abertura e fechamento de caixa
- [x] TASK-047 — Pagamentos de atendimentos
- [x] TASK-048 — Comissões
- [x] TASK-049 — Pagamento de comissões
- [x] TASK-050 — Relatórios financeiros

## FASE 07 — Estoque e fidelização

- [x] TASK-051 — Cadastro de produtos
- [x] TASK-052 — Cadastro de fornecedores
- [x] TASK-053 — Movimentações de estoque
- [x] TASK-054 — Controle de saldo
- [x] TASK-055 — Compras e vendas
- [x] TASK-056 — Programa de fidelidade
- [x] TASK-057 — Cupons
- [x] TASK-058 — Clube de assinatura da barbearia

## FASE 08 — Comercialização SaaS

- [x] TASK-059 — Cadastro de planos
- [x] TASK-060 — Cadastro de assinaturas
- [x] TASK-061 — Controle de funcionalidades e limites
- [x] TASK-062 — Período de teste
- [x] TASK-063 — Upgrade e downgrade
- [ ] TASK-064 — Integração com gateway de pagamento
- [ ] TASK-065 — Webhooks
- [x] TASK-066 — Controle de inadimplência

## FASE 09 — Integrações e indicadores

- [x] TASK-067 — Notificações internas
- [x] TASK-068 — Notificações por e-mail
- [x] TASK-069 — Integração com WhatsApp
- [x] TASK-070 — Lembretes automáticos
- [x] TASK-071 — Dashboard operacional
- [x] TASK-072 — Relatórios gerenciais
- [x] TASK-073 — Exportações

## FASE 10 — Produção

- [x] TASK-074 — Auditoria de segurança
- [x] TASK-075 — Revisão de LGPD
- [x] TASK-076 — Otimização de consultas
- [x] TASK-077 — Testes completos
- [x] TASK-078 — Revisão de responsividade
- [x] TASK-079 — Backup e restauração
- [ ] TASK-080 — Configuração da VPS de produção com Coolify
- [ ] TASK-081 — Deploy
- [ ] TASK-082 — Smoke tests em produção
- [ ] TASK-083 — Revisão final e documentação

## Confirmação de reservas pelo portal

- [x] TASK-084 — Reserva provisória e prazo por empresa
- [x] TASK-085 — Confirmação manual pelo WhatsApp
- [x] TASK-086 — Expiração e liberação de horários

## FASE 11 — Melhorias da revisão de escopo

- [ ] TASK-087 — Hospedagem de produção compatível com PostgreSQL
- [ ] TASK-088 — Suíte de testes completa sem estouro de memória
- [ ] TASK-089 — Integração contínua no GitHub
- [ ] TASK-090 — Monitoramento do Cron e da fila
- [ ] TASK-091 — Rastreamento de erros em produção
- [ ] TASK-092 — Página inicial do produto
- [ ] TASK-093 — Cadastro self-service de empresa com período de teste
- [ ] TASK-094 — Cancelamento e reagendamento pelo cliente
- [ ] TASK-095 — Trilha de auditoria de operações críticas
- [ ] TASK-096 — Anonimização de clientes e exportação de dados do titular (LGPD)
- [ ] TASK-097 — Vários serviços no mesmo agendamento
- [ ] TASK-098 — Lembretes automáticos por WhatsApp
- [ ] TASK-099 — Área do cliente
- [ ] TASK-100 — Modo estrito do Eloquent fora de produção
- [ ] TASK-101 — Testes diretos das Actions financeiras e de estoque
- [ ] TASK-102 — Limpeza periódica de dados técnicos
- [ ] TASK-103 — Agenda visual em grade
- [ ] TASK-104 — Fixar a versão do Node
- [ ] TASK-105 — Remover sobras do esqueleto Laravel
- [ ] TASK-106 — Alinhar a documentação do projeto

> As tarefas podem ser reorganizadas conforme dependências técnicas, com registro neste arquivo e em
> `PROJECT_STATUS.md`.
