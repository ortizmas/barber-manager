# TASK-068 — Notificações por e-mail

## Status

COMPLETED

## Objetivo

Oferecer à equipe da barbearia avisos por e-mail sobre reservas pelo portal e confirmações por link.

## Dependências

TASK-039, TASK-040 e TASK-067. Fila e transporte de e-mail já configuráveis pelo Laravel.

## Escopo

Preferência individual na Agenda, entrega assíncrona e mensagem com o horário no fuso da barbearia e o link para a Agenda.

## Fora do escopo

E-mails a clientes, lembretes, marketing e canais externos das próximas tarefas.

## Regras de negócio

- A preferência começa desativada e o usuário pode alterá-la na própria Agenda.
- Os eventos são enfileirados após a confirmação da transação. Uma reserva rejeitada ou repetição do mesmo link de confirmação não gera novo aviso.
- A fila verifica novamente o usuário ativo, o opt-in e a permissão de visualização antes de enviar.

## Segurança e autorização

A alteração de preferência afeta somente o usuário autenticado autorizado a visualizar a Agenda. A fila restaura o contexto do tenant e consulta o destinatário por ID e empresa. O e-mail e o payload da fila dispensam dados pessoais do cliente e tokens.

## Arquivos relevantes

- `app/Filament/Company/Pages/AppointmentCalendar.php`
- `app/Actions/Appointments/NotifyAppointmentTeam.php`
- `app/Jobs/SendAppointmentEmail.php`
- `app/Notifications/AppointmentTeamEmail.php`
- `database/migrations/2026_12_01_200042_add_appointment_email_opt_in_to_users.php`

## Critérios de aceitação

É possível habilitar e desabilitar os avisos na Agenda. Os dois eventos válidos geram e-mail para usuários autorizados e inscritos da empresa. A fila ignora destinatários externos ou que revogaram a adesão ou perderam a permissão.

## Testes obrigatórios

Validar a preferência na interface, o enfileiramento para os dois eventos, a confirmação repetida, o isolamento entre duas empresas e o e-mail com transporte em memória.

## Decisões técnicas

Usar a fila `database` do projeto. A instalação que entrega e-mails precisa configurar o transporte e o remetente do Laravel e agendar `php artisan queue:work database --stop-when-empty --max-time=50` via Cron. O job tem até três tentativas. Se o servidor SMTP aceitar a mensagem e a conexão cair antes da resposta, uma nova tentativa pode reenviá-la.

## Resultado

Migration aplicada no PostgreSQL local. Pint, build e `git diff --check` passaram. Os testes focados passaram com 30 testes e 328 asserções no PostgreSQL. A suíte completa passou com 327 testes e 2243 asserções no PostgreSQL. O envio foi exercitado com transporte em memória.
