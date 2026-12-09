# AGENTS.md — Regras Permanentes do Projeto

Este arquivo define as regras permanentes que **todo agente de desenvolvimento** (humano ou IA) deve seguir neste repositório.

Ele resume e complementa a especificação principal do projeto (`docs/PROJECT_OVERVIEW.md`) e estabelece as regras de arquitetura, segurança, qualidade, execução, gerenciamento de contexto e continuidade do desenvolvimento.

Em caso de conflito, a segurança e a integridade dos dados prevalecem.

---

## 1. Identidade do projeto

- Nome provisório: **Barber Manager** (nome comercial configurável, sem referências fixas no código).
- Produto: plataforma **SaaS multi-tenant** de gestão de barbearias.
- Idioma do produto/interface: **pt-BR**.
- Idioma do código (classes, métodos, variáveis, migrations): **inglês**.
- Idioma da documentação técnica: **pt-BR**, salvo convenções técnicas.
- Moeda padrão: **BRL**.
- Fuso padrão das barbearias: **America/Sao_Paulo** (configurável por tenant).
- Persistir datas e horários em **UTC** e apresentar no fuso da barbearia.

---

## 2. Stack tecnológica

| Tecnologia | Versão de referência |
|---|---|
| Laravel | 13.x (`laravel/framework ^13.17` instalado) |
| PHP | 8.5 — requisito mínimo conforme dependências instaladas |
| PostgreSQL | 17 |
| Filament | 5.x |
| Livewire / Blade / Alpine.js | Conforme Filament 5 |
| Tailwind CSS | 4.x |
| Vite | 8.x |
| Spatie Laravel Permission | 8.x |
| Testes | PHPUnit 12 |
| Padronização | Laravel Pint |

### Regras

- Utilizar as versões efetivamente instaladas no projeto.
- Consultar `composer.json`, `composer.lock` e `package.json` quando necessário.
- Não instalar dependências desnecessárias.
- Não atualizar dependências sem necessidade concreta.
- Não executar atualizações gerais de dependências para resolver problemas pontuais.
- Não utilizar versões beta ou experimentais sem justificativa técnica registrada em ADR.
- Não substituir tecnologias ou frameworks definidos sem autorização.
- Não assumir compatibilidade com versões anteriores de PHP.
- Validar os requisitos reais de PHP e extensões através do Composer antes do deploy.
- Não utilizar APIs obsoletas de versões anteriores do Laravel ou Filament.

---

## 3. Restrições de infraestrutura

Alvo inicial de produção: infraestrutura econômica, uma VPS compartilhada com outros projetos e sem serviços permanentes além dos contêineres da aplicação e do banco.

> **Provedor de produção:** VPS da Hostinger no Brasil com Coolify. A aplicação roda em contêiner Docker e usa PostgreSQL 17 ([ADR-006](docs/decisions/ADR-006-hosting.md)). Consultar `docs/INFRASTRUCTURE.md` e `docs/DEPLOY_VPS_COOLIFY.md`.

### Docker e root (ADR-006)

- Em produção, a aplicação é entregue como imagem Docker, definida pelo `Dockerfile` do repositório e publicada pelo Coolify.
- O desenvolvimento local e os testes continuam sem exigir Docker.
- O acesso root é usado só pela instalação e administração do servidor. A aplicação roda no contêiner sem privilégios no host.
- Não colocar `.env`, credenciais ou dados de produção na imagem.

### Restrições obrigatórias

Não tornar obrigatórios:

- Docker no desenvolvimento local ou nos testes.
- Kubernetes.
- Redis.
- Laravel Horizon.
- Laravel Octane.
- Workers permanentes.
- WebSockets com servidor próprio.
- Microsserviços.
- Node.js em execução permanente.
- Acesso root para a aplicação.

### Configurações iniciais

- Filas: driver `database`, processado por Cron.
- Cache: `database`.
- Sessões: `database`.
- Assets: compilados no build da imagem ou em ambiente de build.
- Armazenamento inicial: filesystem local.
- Banco de dados: PostgreSQL 17.

A arquitetura deverá permitir migração futura para VPS, Redis, S3 e workers permanentes sem reescrever as regras de negócio.

Não alterar o banco de dados para MySQL ou MariaDB apenas para atender limitações de hospedagem sem autorização explícita.

Não inventar recursos ou capacidades de provedores de infraestrutura.

---

## 4. Arquitetura

Utilizar arquitetura de **Monólito Modular Multi-Tenant**.

Características:

- Uma aplicação Laravel.
- Um banco de dados compartilhado.
- Isolamento por `tenant_id`.
- Separação por domínios de negócio.
- Administração global da plataforma.
- Múltiplas empresas.
- Múltiplas unidades.
- Múltiplos usuários.

### Organização das responsabilidades

Utilizar:

- Actions para operações específicas.
- Services para processos de negócio.
- Policies para autorização.
- Form Requests para validação quando aplicável.
- Enums para estados e tipos.
- Events e Listeners para desacoplamento quando necessário.
- Jobs para operações assíncronas.
- Transações para operações críticas.

### Regras arquiteturais

- Regras de negócio não ficam concentradas em Controllers.
- Regras de negócio não ficam concentradas em componentes Livewire.
- Regras de negócio não ficam concentradas em Resources ou Pages do Filament.
- O isolamento Multi-Tenant não pode depender exclusivamente do Filament.
- Reutilizar Actions, Services, Policies e componentes existentes.
- Não duplicar regras de negócio.
- Não criar abstrações desnecessárias.
- Não introduzir novos padrões arquiteturais sem necessidade.
- Respeitar a estrutura de diretórios existente.
- Priorizar SOLID, Clean Code, DRY e KISS.
- Preferir soluções simples, seguras, testáveis e sustentáveis.

---

## 5. Regras de Multi-Tenancy — críticas

- Todo registro pertencente a um tenant deverá possuir `tenant_id` diretamente ou através de relacionamento com integridade garantida.
- Nunca confiar em `tenant_id` recebido do frontend.
- O backend deverá validar o vínculo do usuário com o tenant.
- Utilizar o contexto de tenant existente no projeto.
- Não criar uma segunda implementação de contexto de tenant.
- Jobs deverão transportar e restaurar explicitamente o contexto do tenant.
- Cache de informações específicas deverá considerar o tenant.
- Arquivos deverão ser isolados por tenant.
- Sem contexto válido, operações sobre dados de tenant deverão falhar de forma segura.

Impedir vazamento entre tenants através de:

- URLs.
- IDs manipulados.
- Formulários.
- Componentes Livewire.
- Resources do Filament.
- Relacionamentos.
- Buscas.
- Exportações.
- Relatórios.
- Arquivos.
- Cache.
- Filas.
- Notificações.
- Operações em lote.

### Integridade

- Validar relacionamentos entre registros do mesmo tenant.
- Impedir associações entre registros de tenants diferentes.
- Utilizar constraints e chaves estrangeiras quando apropriado.
- Utilizar índices compostos por tenant quando necessário.
- Não desabilitar escopos de tenant para contornar problemas de implementação.
- Operações administrativas globais deverão ser explicitamente autorizadas.

### Testes obrigatórios

Criar testes de isolamento com pelo menos dois tenants.

Sempre testar:

- Acesso autorizado.
- Acesso não autorizado.
- Manipulação de identificadores.
- Tentativas de acesso a registros de outra empresa.

---

## 6. Banco de dados

Banco oficial do projeto: **PostgreSQL 17**.

### Convenções

- Nomes de tabelas e campos em inglês.
- Seguir convenções do Laravel.
- Utilizar chaves primárias e estrangeiras.
- Utilizar índices para consultas frequentes.
- Utilizar unicidade composta por tenant quando necessário.
- Utilizar timestamps.
- Utilizar Soft Deletes apenas quando apropriado.
- Utilizar constraints para garantir integridade dos dados.

### Dados financeiros

- Utilizar `DECIMAL` ou `NUMERIC` para valores monetários.
- Nunca utilizar `FLOAT` para dinheiro.
- Preservar registros financeiros e históricos.
- Utilizar cancelamentos, ajustes e estornos auditáveis.
- Impedir operações financeiras duplicadas.

### Migrations

- Verificar migrations existentes antes de criar novas.
- Não criar tabelas ou colunas duplicadas.
- Não modificar migrations já aplicadas em ambientes compartilhados.
- Criar migrations incrementais para alterações posteriores.
- Considerar impacto sobre registros existentes.
- Documentar migrations potencialmente destrutivas.
- Utilizar recursos do PostgreSQL quando trouxerem benefícios concretos.
- Utilizar transações e locks em operações concorrentes críticas.

### Testes

Executar testes críticos de banco de dados, integridade, concorrência e Multi-Tenancy utilizando PostgreSQL.

Não considerar testes exclusivamente em SQLite suficientes para validar comportamentos específicos do PostgreSQL.

---

## 7. Segurança e LGPD

- Toda operação deverá possuir autorização no backend.
- Utilizar Policies e mecanismos de autorização existentes.
- Ocultar botões ou menus não constitui controle de acesso.
- Nunca armazenar senhas em texto puro.
- Criptografar credenciais de integração.
- Nunca commitar `.env`, tokens, senhas ou credenciais.
- Nunca expor `vendor/`, `storage/` privado ou arquivos internos.
- Nunca registrar dados sensíveis desnecessários em logs.
- Validar entradas no backend.
- Validar uploads.
- Aplicar rate limiting em endpoints públicos.
- Implementar proteção contra CSRF, XSS, SQL Injection, IDOR e força bruta.

### Auditoria

Registrar operações críticas contendo, quando aplicável:

- Usuário.
- Tenant.
- Unidade.
- Entidade.
- Operação.
- Data e hora.
- Valores anteriores.
- Valores posteriores.
- Contexto da operação.

### LGPD

- Minimizar a coleta de dados pessoais.
- Respeitar consentimentos de comunicação.
- Proteger informações privadas.
- Controlar exportações.
- Preservar registros cuja retenção seja necessária.
- Permitir anonimização ou exclusão quando aplicável.
- Não expor dados privados em mensagens de erro.

---

## 8. Fluxo de trabalho obrigatório

Trabalhar de maneira incremental, objetiva e organizada.

### Antes de implementar

1. Executar `git status --short`.
2. Identificar alterações existentes.
3. Preservar o trabalho do usuário.
4. Consultar `docs/PROJECT_STATUS.md`.
5. Identificar a tarefa atual.
6. Consultar a especificação da tarefa, quando existente.
7. Verificar somente os arquivos diretamente relacionados.
8. Identificar dependências e migrations relevantes.
9. Definir critérios de aceitação.
10. Iniciar a implementação.

Não transformar o diagnóstico inicial em uma investigação completa do projeto.

### Durante a implementação

- Trabalhar exclusivamente na tarefa atual.
- Reutilizar funcionalidades existentes.
- Criar ou atualizar testes.
- Validar segurança e permissões.
- Verificar isolamento Multi-Tenant.
- Manter o escopo aprovado.
- Registrar decisões importantes.
- Não implementar funcionalidades de tarefas futuras sem necessidade técnica.

### Ao concluir

Executar as validações aplicáveis:

```bash
git status --short
git diff --check
php artisan test
```

Executar Laravel Pint nos arquivos alterados:

```bash
./vendor/bin/pint --dirty
```

Quando houver alterações frontend:

```bash
npm run build
```

Durante o desenvolvimento, priorizar testes específicos da tarefa.

Ao concluir, executar a suíte completa de testes quando o ambiente permitir.

Atualizar:

- `docs/PROJECT_STATUS.md`.
- `docs/TASKS.md`.
- Especificação da tarefa atual.
- `CHANGELOG.md`, quando aplicável.
- ADRs, quando aplicável.

Reportar comandos executados, resultados reais e bloqueios.

Nunca simular resultados.

---

## 9. Autorização obrigatória

Solicitar confirmação antes de executar:

- Operações destrutivas.
- Exclusão de arquivos importantes.
- Exclusão de bancos de dados.
- Alterações em produção.
- Mudanças arquiteturais relevantes.
- Substituição da stack tecnológica.
- Alteração do banco de dados oficial.
- Instalação de dependências pagas.
- Contratação de serviços.
- Uso de credenciais reais em serviços externos.
- Envio de mensagens reais.
- Cobranças reais.
- Push para repositório remoto.

Proibidos sem autorização em ambientes com dados ou alterações importantes:

```bash
git reset --hard
git clean -fd
git push --force
php artisan migrate:fresh
php artisan db:wipe
```

### Autonomia permitida

Não solicitar confirmação para:

- Criação de classes necessárias à tarefa aprovada.
- Criação de testes.
- Refatorações locais de baixo risco.
- Ajustes de validação.
- Correções de bugs relacionados à tarefa.
- Utilização de componentes existentes.
- Criação de migrations incrementais não destrutivas relacionadas ao escopo aprovado.
- Organização de código conforme os padrões existentes.
- Decisões técnicas reversíveis de baixo impacto.

Decisões já aprovadas pelo usuário não deverão ser perguntadas novamente.

---

## 10. Definition of Done

Uma tarefa somente poderá ser considerada concluída quando:

- A funcionalidade estiver implementada.
- As regras de negócio estiverem implementadas.
- As validações estiverem presentes.
- As permissões estiverem presentes.
- O isolamento Multi-Tenant estiver garantido quando aplicável.
- Os testes relevantes estiverem passando.
- A interface estiver funcional.
- A interface estiver responsiva quando aplicável.
- A documentação estiver atualizada.
- Não houver exposição de credenciais.
- Não houver regressões conhecidas não documentadas.
- O `git diff` tiver sido revisado.
- Os critérios de aceitação tiverem sido atendidos.

Não declarar concluída uma tarefa apenas porque os arquivos foram criados.

Não utilizar placeholders, TODOs ou implementações simuladas em operações declaradas como concluídas, exceto integrações futuras explicitamente documentadas.

Quando uma validação obrigatória não puder ser executada, registrar a limitação e utilizar o status apropriado, como `BLOCKED` ou `PENDING_VALIDATION`.

---

## 11. Gerenciamento de contexto e economia de tokens

**Seção obrigatória para todos os agentes de IA, especialmente TRAE SOLO, Codex e agentes equivalentes.**

O objetivo é reduzir desperdício de contexto, leituras repetitivas, investigações excessivas e interrupções por limites de utilização.

### 11.1. Contexto mínimo necessário

Ao iniciar uma tarefa, consultar preferencialmente:

1. `AGENTS.md`.
2. `docs/PROJECT_STATUS.md`.
3. `docs/tasks/TASK-XXX.md`, quando existente.
4. A entrada correspondente em `docs/TASKS.md`.
5. Arquivos diretamente relacionados à implementação.

Consultar outros documentos somente quando houver necessidade concreta.

Não reler integralmente:

- `MASTER_PROMPT.md`.
- `docs/PROJECT_OVERVIEW.md`.
- `docs/ARCHITECTURE.md`.
- `docs/DATABASE.md`.
- `docs/ROADMAP.md`.

Esses documentos são referências permanentes e deverão ser consultados apenas nas seções relevantes para a tarefa.

### 11.2. Leituras de arquivos

- Não realizar leitura indiscriminada do repositório.
- Não ler dezenas de arquivos sem objetivo específico.
- Não repetir a leitura de arquivos cujo conteúdo relevante já esteja disponível no contexto.
- Não reler arquivos após compactação se houver resumo suficiente e confiável.
- Verificar novamente um arquivo quando ele tiver sido alterado ou quando houver dúvida sobre seu conteúdo atual.
- Utilizar buscas direcionadas por classe, método, namespace ou funcionalidade.
- Preferir consultar trechos relevantes de arquivos extensos.
- Não analisar módulos que não estejam relacionados à tarefa.
- Não executar buscas repetitivas utilizando termos equivalentes sem justificativa.

### 11.3. Diretório vendor

Não explorar indiscriminadamente:

```text
vendor/
node_modules/
storage/logs/
.git/
```

A consulta ao diretório `vendor/` é permitida quando necessária para confirmar:

- Assinatura de métodos.
- Contratos.
- APIs disponíveis.
- Compatibilidade com a versão instalada.
- Comportamento específico de componentes.
- Pontos de extensão do framework.

Realizar consultas pontuais.

Não modificar arquivos dentro de `vendor/` ou `node_modules/`.

### 11.4. Limites operacionais de investigação

Utilizar como referência:

| Atividade | Limite inicial recomendado |
|---|---|
| Leitura de arquivos diretamente relevantes | 5 a 12 |
| Buscas direcionadas | 3 a 8 |
| Consulta a documentação adicional | Conforme necessidade concreta |
| Plano inicial | 3 a 7 passos objetivos |
| Tarefas simultâneas | 1 |
| Replanejamento | Somente diante de mudança ou bloqueio real |

Esses limites são referências de eficiência, não restrições absolutas.

Quando for necessário ultrapassá-los, justificar objetivamente a necessidade e evitar repetir investigações anteriores.

Nunca comprometer segurança, integridade dos dados ou qualidade dos testes apenas para reduzir consumo de tokens.

### 11.5. Prioridade de execução

Após obter contexto suficiente:

**Implementar → Testar → Corrigir → Documentar.**

Não permanecer indefinidamente no ciclo:

**Investigar → Pesquisar → Reinvestigar → Replanejar.**

Não reiniciar toda a investigação diante de dúvidas pontuais.

Quando houver duas soluções tecnicamente válidas, escolher a mais simples e compatível com a arquitetura existente.

---

## 12. Execução por tarefa

Trabalhar em apenas uma tarefa principal por vez.

Exemplos:

```text
TASK-025 — Configurações da empresa
TASK-026 — Cadastro de clientes
TASK-027 — Cadastro de profissionais
```

### Regras

- Não iniciar várias tarefas simultaneamente.
- Não expandir o escopo sem justificativa.
- Não implementar antecipadamente módulos futuros.
- Não alterar funcionalidades concluídas sem necessidade.
- Não refatorar módulos não relacionados.
- Não realizar melhorias genéricas fora do escopo atual.
- Registrar melhorias identificadas como tarefas futuras.
- Não iniciar automaticamente a próxima tarefa, salvo autorização explícita.
- Ao concluir, apresentar o relatório e encerrar a execução da tarefa atual.

---

## 13. Especificações individuais de tarefas

Manter as especificações em:

```text
docs/tasks/
├── TASK-025.md
├── TASK-026.md
├── TASK-027.md
└── ...
```

Criar especificações conforme as tarefas forem iniciadas.

Não gerar antecipadamente dezenas de arquivos apenas para preencher o roadmap.

Cada especificação deverá conter:

```markdown
# TASK-XXX — Nome da tarefa

## Status

PENDING

## Objetivo

Descrição objetiva da funcionalidade.

## Dependências

Tarefas e componentes necessários.

## Escopo

Funcionalidades que serão implementadas.

## Fora do escopo

Funcionalidades que não pertencem à tarefa.

## Regras de negócio

Regras específicas da implementação.

## Segurança e autorização

Permissões e isolamento Multi-Tenant.

## Arquivos relevantes

Classes, migrations e componentes relacionados.

## Critérios de aceitação

Condições necessárias para considerar a tarefa concluída.

## Testes obrigatórios

Cenários que deverão ser validados.

## Decisões técnicas

Decisões relevantes e justificativas.

## Resultado

Resumo da implementação e validações.
```

A especificação individual deverá fornecer contexto suficiente para uma nova sessão retomar a tarefa sem analisar novamente todo o projeto.

---

## 14. Persistência de contexto e continuidade

O arquivo `docs/PROJECT_STATUS.md` é a fonte oficial do estado atual do desenvolvimento.

Não depender exclusivamente do histórico de conversa do agente.

### Atualização obrigatória

Atualizar o estado quando:

- Uma tarefa for iniciada.
- Uma decisão técnica importante for tomada.
- Uma etapa relevante for concluída.
- Uma implementação parcial precisar ser interrompida.
- Um bloqueio for encontrado.
- Os testes forem executados.
- A tarefa for concluída.
- Uma compactação de contexto estiver prevista, quando possível.

### Estrutura recomendada

```markdown
## Tarefa atual

TASK-XXX — Nome da tarefa

## Status

IN_PROGRESS

## Objetivo atual

Descrição resumida.

## Decisões aprovadas

- Decisão 1.
- Decisão 2.

## Arquivos relevantes

- app/...
- tests/...

## Implementações concluídas

- Item concluído.

## Implementações pendentes

- Item pendente.

## Testes

- Comandos executados.
- Resultados reais.

## Bloqueios

- Nenhum ou descrição objetiva.

## Próximo passo concreto

Descrição exata da próxima ação.
```

### Regras

- Registrar somente informações úteis para continuidade.
- Não transformar `PROJECT_STATUS.md` em um histórico completo de conversas.
- Não duplicar toda a documentação do projeto.
- Manter o registro atualizado, compacto e objetivo.
- Preservar decisões aprovadas pelo usuário.

---

## 15. Recuperação de sessão interrompida

Quando uma sessão for interrompida por:

- Limite de utilização.
- Limite de tokens.
- Compactação de contexto.
- Falha do agente.
- Encerramento do IDE.
- Falha de ferramenta.
- Reinício de sessão.

Executar:

1. Ler `AGENTS.md`.
2. Ler `docs/PROJECT_STATUS.md`.
3. Ler a especificação da tarefa atual.
4. Executar `git status --short`.
5. Executar `git diff --stat`.
6. Identificar alterações parciais.
7. Consultar somente arquivos relevantes.
8. Identificar o próximo passo concreto.
9. Retomar a implementação.

### Proibições

- Não reiniciar o projeto.
- Não reinstalar dependências existentes.
- Não repetir integralmente o diagnóstico inicial.
- Não descartar alterações parciais.
- Não refazer tarefas concluídas.
- Não perguntar novamente decisões aprovadas.
- Não repetir toda a investigação anterior.
- Não executar operações destrutivas para recuperar contexto.

Caso o registro de continuidade esteja incompleto, reconstruir apenas o contexto mínimo necessário através do Git, da documentação e dos arquivos diretamente relacionados.

---

## 16. Controle de status das tarefas

Utilizar os seguintes status:

| Status | Significado |
|---|---|
| `PENDING` | Ainda não iniciada |
| `IN_PROGRESS` | Em implementação |
| `BLOCKED` | Possui impedimento real |
| `PENDING_VALIDATION` | Implementada, aguardando validação |
| `IN_REVIEW` | Em revisão |
| `COMPLETED` | Concluída e validada |
| `CANCELED` | Cancelada mediante decisão registrada |

Não declarar uma tarefa como `COMPLETED` sem atender à Definition of Done.

Se houver falha em testes obrigatórios ou impossibilidade de validar comportamento crítico, registrar o status correspondente.

---

## 17. Estratégia de testes

Criar testes durante a implementação.

Não deixar todos os testes para o final do projeto.

### Desenvolvimento incremental

Priorizar testes específicos:

```bash
php artisan test --filter=NomeDoTeste
```

Ou:

```bash
php artisan test tests/Feature/CaminhoDoTeste.php
```

Depois de estabilizar a funcionalidade, executar testes de regressão relevantes.

Ao concluir a tarefa, executar a suíte completa:

```bash
php artisan test
```

Quando o ambiente impedir a execução da suíte completa, documentar a limitação.

### Regras obrigatórias

- Não modificar testes apenas para ocultar falhas.
- Não remover testes de segurança para permitir que a implementação passe.
- Não desabilitar Policies durante testes para contornar erros.
- Não substituir validações reais por mocks inadequados.
- Não utilizar banco de produção para executar testes.
- Garantir isolamento do ambiente de testes.
- Não declarar testes aprovados sem execução real.
- Utilizar PostgreSQL nos testes que dependam de seu comportamento específico.

### Testes prioritários

- Autenticação.
- Autorização.
- Multi-Tenancy.
- Integridade relacional.
- Validação de dados.
- Concorrência.
- Operações financeiras.
- Idempotência.
- Agendamentos conflitantes.
- Uploads e arquivos privados.
- Webhooks.

---

## 18. Desenvolvimento com Filament 5

Utilizar os padrões compatíveis com a versão instalada do Filament.

### Regras

- Reutilizar os Panel Providers existentes.
- Respeitar a separação entre painel Master e painel da barbearia.
- Não misturar Resources administrativos globais com Resources de tenants.
- Utilizar componentes nativos do Filament sempre que possível.
- Utilizar Pages, Resources, Widgets e Schemas conforme a responsabilidade.
- Reutilizar componentes de interface existentes.
- Não implementar mecanismos paralelos para recursos já oferecidos pelo Filament.
- Não criar customizações complexas sem necessidade.
- Não utilizar exemplos de Filament 2, 3 ou 4 sem verificar compatibilidade.
- Não modificar arquivos do Filament dentro de `vendor/`.
- Garantir autorização no backend, independentemente da visibilidade dos componentes.

### Regras de negócio

Resources e Pages deverão:

- Receber e validar os dados.
- Autorizar operações.
- Invocar Actions ou Services existentes.
- Apresentar resultados ao usuário.

Não duplicar regras de negócio dentro de formulários ou callbacks do Filament.

---

## 19. Design e experiência do usuário

O sistema deverá possuir aparência profissional de produto SaaS comercial.

### Padrões

- Interface moderna.
- Sidebar lateral esquerda.
- Navegação consistente.
- Hierarquia visual.
- Responsividade.
- Componentes reutilizáveis.
- Modo claro e escuro, conforme suporte existente.
- Acessibilidade.
- Estados vazios informativos.
- Feedback de operações.
- Validação de formulários.
- Mensagens em português do Brasil.
- Confirmação de ações destrutivas.
- Indicadores de carregamento quando apropriado.

### Restrições

- Não modificar a identidade visual global para implementar uma tarefa pontual.
- Não criar uma segunda biblioteca de componentes sem necessidade.
- Não utilizar estilos inconsistentes.
- Não duplicar componentes existentes.
- Não comprometer a responsividade.
- Não utilizar dados fictícios em dashboards considerados concluídos.
- Não implementar efeitos visuais que prejudiquem desempenho ou usabilidade.

---

## 20. Performance

Priorizar uma aplicação eficiente em infraestrutura econômica.

### Regras

- Evitar consultas N+1.
- Utilizar eager loading quando apropriado.
- Utilizar paginação.
- Criar índices adequados.
- Evitar carregar tabelas completas em memória.
- Evitar consultas repetitivas.
- Utilizar processamento em lotes.
- Evitar polling desnecessário.
- Evitar excesso de requisições Livewire.
- Evitar consultas pesadas em dashboards.
- Otimizar arquivos e imagens.
- Utilizar cache quando houver benefício concreto.
- Considerar o tenant nas chaves de cache.

Não implementar otimizações prematuras sem necessidade.

Não introduzir Redis ou infraestrutura adicional apenas para resolver problemas que podem ser corrigidos com consultas eficientes.

---

## 21. Git e preservação do trabalho

Antes de alterações:

```bash
git status --short
git diff --stat
```

Quando necessário:

```bash
git diff
git log -5 --oneline
```

### Regras

- Preservar alterações existentes do usuário.
- Não sobrescrever arquivos modificados sem analisar as diferenças.
- Não descartar alterações de outros agentes.
- Não realizar refatorações fora do escopo.
- Não executar operações destrutivas.
- Não incluir credenciais no Git.
- Não alterar o histórico do repositório sem autorização.
- Não executar `git push` sem autorização.
- Não criar commits automaticamente, salvo autorização ou fluxo previamente aprovado.
- Apresentar sugestão de mensagem de commit ao concluir a tarefa.

Exemplos:

```text
feat(settings): implement tenant company settings
feat(customers): implement customer management
feat(professionals): implement professional management
fix(tenancy): prevent cross-tenant access
test(settings): verify tenant settings authorization
docs(tasks): update task implementation status
```

---

## 22. Documentação e decisões arquiteturais

Manter a documentação sincronizada com a implementação.

### Fontes principais

| Arquivo | Responsabilidade |
|---|---|
| `AGENTS.md` | Regras permanentes de desenvolvimento |
| `docs/PROJECT_OVERVIEW.md` | Especificação geral do produto |
| `docs/ARCHITECTURE.md` | Arquitetura |
| `docs/DATABASE.md` | Modelagem do banco |
| `docs/ROADMAP.md` | Ordem de implementação |
| `docs/TASKS.md` | Controle das tarefas |
| `docs/PROJECT_STATUS.md` | Estado atual do desenvolvimento |
| `docs/tasks/TASK-XXX.md` | Especificação da tarefa |
| `docs/INFRASTRUCTURE.md` | Infraestrutura |
| `docs/decisions/` | Decisões arquiteturais |

### Regras

- Consultar a documentação relevante, não todos os documentos.
- Atualizar somente os documentos afetados.
- Não duplicar informações em vários arquivos sem necessidade.
- Não criar documentação que descreva funcionalidades inexistentes.
- Não alterar requisitos aprovados sem autorização.
- Registrar decisões arquiteturais relevantes em ADRs.
- Não criar ADR para decisões triviais de implementação.

---

## 23. Comunicação e redução de respostas desnecessárias

Agentes deverão comunicar-se de maneira objetiva.

### Evitar

- Explicações extensas antes de cada leitura.
- Narrativas repetitivas de investigação.
- Relatórios intermediários sem informação relevante.
- Repetição da descrição da tarefa.
- Repetição de requisitos já conhecidos.
- Apresentação desnecessária de arquivos completos.
- Perguntas sobre decisões anteriormente aprovadas.
- Planos excessivamente detalhados para tarefas simples.

### Comunicar quando houver

- Decisão técnica relevante.
- Bloqueio real.
- Risco de segurança.
- Incompatibilidade.
- Falha significativa de testes.
- Mudança necessária de escopo.
- Operação que exija autorização.
- Conclusão de uma etapa relevante.

Priorizar a implementação efetiva em vez de narrar cada operação executada.

Não omitir bloqueios, falhas ou riscos importantes para economizar tokens.

---

## 24. Relatório final obrigatório

Ao concluir uma tarefa, apresentar um relatório objetivo.

Utilizar preferencialmente:

```markdown
## TASK-XXX — Nome da tarefa

Status: COMPLETED

### Implementação

- Funcionalidade implementada.
- Regra de negócio implementada.

### Arquivos principais

- app/...
- tests/...

### Validações

- Testes específicos: resultado real.
- Suíte completa: resultado real.
- Laravel Pint: resultado real.
- Build: resultado real ou não aplicável.
- Git diff --check: resultado real.

### Segurança

- Autorização: validada ou pendente.
- Multi-Tenancy: validado ou pendente.

### Pendências

- Nenhuma ou descrição objetiva.

### Commit sugerido

feat(module): description

### Próxima tarefa

TASK-XXX — Nome da próxima tarefa.
```

Não apresentar relatórios excessivamente extensos.

Não repetir toda a especificação da tarefa.

Não iniciar automaticamente a próxima tarefa sem autorização.

---

## 25. Tratamento de bloqueios

Quando encontrar um bloqueio:

1. Identificar a causa concreta.
2. Verificar se existe solução dentro da arquitetura atual.
3. Avaliar alternativas de baixo risco.
4. Implementar partes independentes e desbloqueadas quando apropriado.
5. Registrar o bloqueio em `docs/PROJECT_STATUS.md`.
6. Solicitar autorização somente quando necessário.

Não repetir indefinidamente comandos que falham pela mesma causa.

Não reinstalar dependências indiscriminadamente.

Não modificar a arquitetura inteira para resolver um problema isolado.

Não ocultar falhas.

Não inventar resultados.

Quando uma decisão depender de informação indisponível, registrar exatamente qual informação é necessária.

---

## 26. Compactação de contexto

Após compactação automática ou manual do histórico:

- Não presumir que a implementação precisa ser reiniciada.
- Consultar o estado persistido em `docs/PROJECT_STATUS.md`.
- Consultar a especificação da tarefa atual.
- Verificar alterações através do Git.
- Reutilizar decisões anteriormente registradas.
- Retomar o próximo passo concreto.
- Reler somente os arquivos cujo contexto seja indispensável.

Não repetir todas as buscas, leituras e análises realizadas antes da compactação.

Se houver risco de atingir limites de utilização e o agente puder identificá-lo, priorizar:

1. Preservar o código implementado.
2. Registrar decisões.
3. Registrar testes executados.
4. Registrar pendências.
5. Atualizar o próximo passo concreto.

---

## 27. Ordem de prioridade

Em qualquer decisão, respeitar a seguinte ordem:

1. Segurança.
2. Integridade dos dados.
3. Isolamento Multi-Tenant.
4. Requisitos funcionais aprovados.
5. Arquitetura estabelecida.
6. Qualidade do código.
7. Testabilidade.
8. Manutenibilidade.
9. Performance.
10. Experiência do usuário.
11. Eficiência no consumo de contexto e tokens.

Economia de tokens nunca deverá justificar a remoção de testes críticos, validações, controles de acesso ou mecanismos de segurança.

---

## 28. Regras absolutas para agentes de IA

- Trabalhar em uma tarefa por vez.
- Não reiniciar o projeto.
- Não repetir investigações sem necessidade.
- Não reler todo o repositório.
- Não reler todo o Prompt Mestre a cada tarefa.
- Não explorar `vendor/` indiscriminadamente.
- Não duplicar regras de negócio.
- Não duplicar componentes existentes.
- Não implementar funcionalidades fora do escopo.
- Não alterar decisões aprovadas sem autorização.
- Não perguntar novamente informações já disponíveis.
- Não modificar arquivos fora do workspace sem autorização.
- Não executar operações destrutivas.
- Não comprometer o isolamento Multi-Tenant.
- Não alterar o banco de dados oficial sem autorização.
- Não expor informações privadas.
- Não ignorar testes críticos.
- Não fabricar resultados.
- Não declarar tarefas incompletas como concluídas.
- Não iniciar outra tarefa automaticamente.
- Manter o estado do projeto persistido.
- Priorizar implementação efetiva.
- Preservar o trabalho realizado.
- Utilizar o mínimo de contexto necessário, sem comprometer a qualidade.
- Entregar código profissional, funcional, seguro e sustentável.

**A documentação orienta o desenvolvimento; não substitui a implementação.**

**A análise deve existir para permitir a execução, não para impedir o progresso.**