# AGENTS.md — Regras Permanentes do Projeto

Este arquivo define as regras permanentes que **todo agente de desenvolvimento** (humano ou IA)
deve seguir neste repositório. Ele resume e complementa o Prompt Mestre do projeto
(`docs/PROJECT_OVERVIEW.md`). Em caso de conflito, a segurança e a integridade dos dados
prevalecem.

## 1. Identidade do projeto

- Nome provisório: **Barber Manager** (nome comercial configurável, sem referências fixas no código).
- Produto: plataforma **SaaS multi-tenant** de gestão de barbearias.
- Idioma do produto/interface: **pt-BR**. Idioma do código (classes, métodos, variáveis, migrations): **inglês**.
- Moeda padrão: **BRL**. Fuso padrão das barbearias: **America/Sao_Paulo** (configurável por tenant).
- Persistir datas/horas em **UTC**; apresentar no fuso da barbearia.

## 2. Stack

| Tecnologia | Versão de referência |
|---|---|
| Laravel | 13.x (`laravel/framework ^13.17` instalado) |
| PHP | 8.5 (mínimo exigido pelo projeto: 8.3) |
| PostgreSQL | 17 |
| Filament | 5.x |
| Livewire / Blade / Alpine.js | conforme Filament 5 |
| Tailwind CSS | 4.x |
| Vite | 8.x |
| Spatie Laravel Permission | 8.x |
| Testes | PHPUnit 12 |
| Padronização | Laravel Pint |

Não instalar dependências desnecessárias. Não usar versões beta/experimentais sem justificativa
técnica registrada em ADR.

## 3. Restrições de infraestrutura (obrigatórias)

Alvo de produção: **hospedagem compartilhada** (sem root, sem serviços permanentes).

> **Em revisão:** o banco de produção é **PostgreSQL** (ADR-005). A hospedagem compartilhada
> anteriormente escolhida (**Hostinger Premium**) **não oferece PostgreSQL**; portanto o provedor
> de produção precisa ser revalidado/definido. Ver `docs/INFRASTRUCTURE.md`.

- Proibido tornar obrigatórios: Docker, Kubernetes, Redis, Horizon, Octane, workers permanentes,
  WebSockets com servidor próprio, microsserviços, Node.js em execução permanente, acesso root.
- Filas: driver `database` processado por Cron (`queue:work ... --stop-when-empty`).
- Cache e sessões: `database`.
- Assets: compilados localmente/em build (`npm run build`) e enviados para produção.
- A arquitetura deve permitir migração futura para VPS/Redis/S3 sem reescrever regras de negócio.

## 4. Arquitetura

- **Monólito modular multi-tenant**, um banco de dados, isolamento por `tenant_id`.
- Regras de negócio **não** ficam em Controllers, componentes Livewire nem Resources do Filament.
- Usar: Actions (operações), Services (processos), Policies (autorização), Form Requests (validação),
  Enums (estados/tipos), Events/Listeners (desacoplamento), Jobs (assíncrono), transações (operações críticas).
- O isolamento multi-tenant **não pode depender exclusivamente do Filament**.

## 5. Regras de multi-tenancy (críticas)

- Todo registro pertencente a um tenant tem `tenant_id` (direto ou via relacionamento com integridade garantida).
- Nunca confiar em `tenant_id` vindo do frontend. O backend valida o vínculo do usuário com o tenant.
- Impedir vazamento entre tenants via URL, IDs manipulados, formulários, Livewire, relacionamentos,
  exportações, buscas, relatórios, arquivos, cache, filas e notificações.
- Jobs devem transportar e restaurar explicitamente o contexto do tenant.
- Sem contexto válido, operações sobre dados de tenant devem **falhar de forma segura**.
- Testes de isolamento com **pelo menos dois tenants** são obrigatórios.

## 6. Banco de dados

- Nomes de tabelas/campos em inglês, seguindo convenções do Laravel.
- Valores monetários: `DECIMAL`. **Nunca** `FLOAT` para dinheiro.
- Índices para consultas frequentes; unicidade composta por tenant quando necessário.
- Preservar registros financeiros/históricos; usar cancelamento/estorno auditável, não exclusão.
- Soft Deletes apenas quando apropriado.

## 7. Segurança e LGPD

- Toda operação tem autorização no backend (Policies). Ocultar botões/menus **não** é controle de acesso.
- Nunca armazenar senhas em texto puro; credenciais de integração criptografadas.
- Nunca commitar `.env` nem credenciais. Nunca expor `vendor/`, `storage/` privado ou arquivos internos.
- Proteção contra CSRF, XSS, SQL Injection, IDOR, força bruta; rate limiting em endpoints públicos.
- Registrar auditoria de operações críticas (usuário, tenant, unidade, entidade, operação, data,
  valores antes/depois, contexto).

## 8. Fluxo de trabalho obrigatório

Antes de alterar código:

1. `git status` e análise das alterações existentes (preservar trabalho do usuário).
2. Consultar a documentação em `docs/` e o `docs/PROJECT_STATUS.md`.
3. Verificar dependências e migrations existentes.

Ao concluir uma tarefa:

```bash
git status --short
git diff --check
php artisan test
```

- Atualizar `docs/PROJECT_STATUS.md` e, quando aplicável, `CHANGELOG.md` e ADRs.
- Reportar comandos executados, resultados reais e bloqueios. **Nunca simular resultados.**

## 9. Autorização obrigatória (pedir confirmação)

Operações destrutivas, exclusão de arquivos/banco importantes, alterações em produção, mudanças
arquiteturais relevantes, dependências pagas, uso de credenciais reais, envio de mensagens reais,
cobranças reais e `git push`. Proibidos sem autorização: `git reset --hard`, `git clean -fd`,
`git push --force`, `php artisan migrate:fresh` em ambiente com dados.

## 10. Definição de concluído (Definition of Done)

Uma tarefa só é considerada concluída quando: funcionalidade implementada; validações e permissões
presentes; isolamento multi-tenant garantido quando aplicável; testes relevantes passando; interface
funcional e responsiva quando aplicável; documentação atualizada; sem exposição de credenciais; sem
regressões não documentadas; `git diff` revisado.

**Não** declarar concluída uma tarefa apenas porque os arquivos foram criados. **Não** usar
placeholders/TODOs em operações declaradas como concluídas (exceto integrações futuras documentadas).
