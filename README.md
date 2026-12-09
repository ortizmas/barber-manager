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

## Funcionalidades e limites dos planos

No [Painel Master → Planos SaaS](http://localhost:8000/admin/planos), edite o plano e abra **Funcionalidades e limites**. Em **Acesso aos módulos**, marque os recursos que devem ficar bloqueados. Em **Limites de cadastro**, deixe o campo em branco para liberar cadastros sem limite ou informe `0` para impedir novos cadastros.

Ao abrir a página de um módulo bloqueado, a equipe recebe o aviso **Módulo não incluído no plano** e pode voltar à visão geral.

## Tutorial de acesso para suporte

1. Entre no **Painel Master** e abra **Plataforma → Empresas**.
2. Na linha da empresa, clique em **Acessar em suporte**.
3. Selecione um usuário ativo da empresa, informe sua senha atual e o motivo do acesso, e clique em **Iniciar suporte**.
4. No painel da empresa, use os recursos disponíveis para o usuário selecionado. A faixa **Modo suporte** mostra a conta em uso e o horário de expiração.
5. Clique em **Encerrar suporte** para retornar à lista de empresas no Master. Após 30 minutos, o acesso expira e é preciso entrar novamente no Master.

A empresa precisa estar ativa. Bloqueios do período de teste ou da assinatura também se aplicam no modo suporte. Na linha da empresa, **Histórico de suporte** mostra os 20 acessos mais recentes, com administrador, usuário, motivo e horários.

## Tutorial de agendamento online

### 1. Cadastre a barbearia e confira a unidade

1. No **Painel Master**, abra **Plataforma → Empresas** e crie a empresa. Preencha também os dados do proprietário e da unidade principal. O cadastro cria a unidade e envia ao proprietário um convite para definir a senha.
2. Anote o **Slug** na lista de empresas. Ele identifica a barbearia nos endereços do painel e do portal.
3. Se precisar de outra unidade, use **Plataforma → Unidades** no Master. Confira se a unidade que receberá as reservas está ativa.

### 2. Cadastre o serviço e vincule o profissional

No **painel da barbearia**:

1. Abra **Cadastros → Categorias de serviços** e crie uma categoria se precisar de uma nova.
2. Vá a **Cadastros → Serviços** e cadastre o atendimento. Informe **Nome**, **Categoria**, **Preço** e **Duração** em minutos. Mantenha o serviço ativo e salve.
3. Vá a **Cadastros → Profissionais** e crie ou edite o profissional. Em **Serviços oferecidos**, abra a lista para ver as primeiras opções ou digite parte do nome para buscar no catálogo. Selecione os serviços que ele realiza. Mantenha o profissional ativo e salve. Esse vínculo é necessário para que o portal ofereça a reserva.

### 3. Cadastre os horários de trabalho

1. Abra **Agendamentos → Horários de trabalho** e crie um horário.
2. Selecione o **Profissional** e a **Unidade**. Em **Aplicar horário a**, escolha **Todas as semanas**, **Uma semana específica** ou **Um mês específico**. Para um período específico, indique uma data dentro dele.
3. Marque os dias desejados ou use **Segunda a sexta** ou **Todos os dias**. Informe **Início** e **Término**, deixe o horário ativo e salve. A mesma faixa será aplicada aos dias selecionados. Se houver sobreposição em um deles, a escala inteira será recusada.
4. Para feriados, folgas ou outras exceções, use **Agendamentos → Bloqueios e indisponibilidades**.

### 4. Ative o portal e confira a reserva como cliente

1. No painel da barbearia, entre com uma conta que possa gerenciar as configurações. Abra **Empresa → Configurações da empresa → Agendamento público**, ligue **Habilitar reservas pelo portal** e salve. Para desativar, desligue a mesma opção e salve.
2. Abra **Abrir portal** nessa seção ou use `/agendar/{slug}`. O controle de ativação fica no painel da barbearia.
3. No portal, escolha o **Profissional** para ver os serviços que ele oferece. Selecione o **Serviço**, confira a **Unidade** e a **Data** e clique em **Buscar horários**.
4. Para fazer uma reserva, escolha um horário, informe nome e telefone com DDD e clique em **Reservar horário**. A equipe pode consultar a reserva em **Agendamentos → Agenda**.

### Prazo para confirmar reservas

Em **Empresa → Configurações da empresa → Agendamento público**, preencha **Prazo para confirmar** em minutos para ativar a reserva provisória em novos agendamentos pelo portal. O cliente verá o vencimento no horário da barbearia. Deixe o campo em branco para usar o prazo padrão de 120 minutos. O portal limita a três reservas pendentes por telefone em cada empresa.

### Confirme a reserva pelo WhatsApp

1. O cliente pode marcar a autorização de contato pelo WhatsApp ao reservar pelo portal.
2. Na **Agenda**, localize a reserva com **Aguardando confirmação** e clique em **Gerar link**.
3. Com a autorização registrada, clique em **Abrir no WhatsApp**, confira a mensagem preenchida e envie pelo WhatsApp. Também é possível copiar o link para compartilhar com o cliente.
4. O cliente abre o link e clica em **Confirmar agendamento**. A Agenda passa a mostrar **Confirmado**.

O link vence no primeiro limite aplicável entre 48 horas da emissão, o início do atendimento e o prazo da reserva. Se a reserva vencer sem confirmação, o horário volta a ficar disponível automaticamente. A **Agenda** registra a reserva como **Expirado** após a próxima execução do agendador ou assim que o horário for reservado novamente.

### Se o portal não mostrar opções

| O que aparece | O que conferir |
|---|---|
| **Agendamento online indisponível** | Confira o slug, se a empresa está ativa, se o portal foi habilitado e se a assinatura permite acesso ao portal. |
| **Ainda não há atendimentos disponíveis para reserva online** | Confira se há uma unidade e um serviço ativos e se pelo menos um profissional ativo está vinculado a um serviço ativo em **Serviços oferecidos**. |
| **Nenhum horário disponível** após a busca | Confira se o profissional oferece o serviço escolhido e tem um turno ativo naquela unidade e dia da semana. Verifique também bloqueios, reservas existentes e se há tempo livre para a duração do serviço. |

## Docker local (opcional)

Para rodar no Mac a mesma imagem que vai para produção (app, PostgreSQL 17, agendador e fila), veja
[docs/DOCKER_LOCAL.md](docs/DOCKER_LOCAL.md). O desenvolvimento e os testes acima não dependem de
Docker.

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
- [docs/DEPLOY_VPS_COOLIFY.md](docs/DEPLOY_VPS_COOLIFY.md) — implantação
