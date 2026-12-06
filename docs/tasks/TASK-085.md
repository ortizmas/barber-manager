# TASK-085 — Confirmação manual pelo WhatsApp

## Status

COMPLETED

## Objetivo

Permitir que a equipe acompanhe reservas provisórias na Agenda e compartilhe pelo WhatsApp um link individual com validade limitada pelo prazo da reserva.

## Dependências

TASK-040, TASK-069 e TASK-084.

## Escopo

- Mostrar na Agenda a situação da confirmação e o prazo no fuso da barbearia.
- Oferecer ao cliente uma autorização opcional de contato pelo WhatsApp ao reservar em um portal com prazo configurado.
- Reutilizar **Gerar link** e **Abrir no WhatsApp**, com mensagem preenchida para envio manual.
- Informar na mensagem a validade do link de confirmação da reserva provisória.

## Fora do escopo

Envio automático, código de verificação, alteração do fluxo de pagamentos e liberação automática de horários vencidos (TASK-086).

## Regras de negócio

O link vence no primeiro limite aplicável entre 48 horas da emissão, o início do atendimento e o vencimento da reserva provisória. Gerar novo link ou reagendar invalida o link anterior. O cliente confirma por uma ação explícita na página do link. A equipe pode copiar o link sem depender do WhatsApp.

## Segurança e autorização

Só a equipe autorizada a alterar o agendamento pode gerar o link. O WhatsApp exige telefone válido, cadastro ativo e autorização de contato. A confirmação por link mantém validação do token, CSRF, isolamento multi-tenant e histórico de transição. A autorização do portal se aplica à conta criada pela reserva e não atualiza clientes existentes com o mesmo telefone.

## Arquivos relevantes

- `app/Actions/Appointments/IssueAppointmentConfirmation.php`
- `app/Actions/Appointments/ShareConfirmationOnWhatsApp.php`
- `app/Filament/Company/Pages/AppointmentCalendar.php`
- `resources/views/filament/company/pages/appointment-calendar.blade.php`
- `resources/views/booking/show.blade.php`
- `tests/Feature/Appointments/AppointmentConfirmationTest.php`
- `tests/Feature/Booking/PublicBookingTest.php`

## Critérios de aceitação

- A Agenda identifica reservas pendentes e prazos vencidos.
- A equipe autorizada pode abrir a mensagem de uma reserva elegível no WhatsApp quando houver autorização.
- O link perde a validade no prazo e abrir a página nunca confirma a reserva automaticamente.
- Reservas de outras empresas, links substituídos e links de horários reagendados são rejeitados.

## Testes obrigatórios

Cobrir consentimento explícito e ausente, mensagem no fuso da empresa, vencimento, confirmação por POST, idempotência, rotação e invalidação no reagendamento, permissões e isolamento entre empresas.

## Decisões técnicas

Reutilizar o consentimento de WhatsApp e o mecanismo de confirmação existentes. O usuário envia a mensagem diretamente pelo WhatsApp.

## Resultado

- 21 testes específicos e 263 asserções passaram no PostgreSQL.
- A suíte completa passou no PostgreSQL com 361 testes e 2646 asserções.
- Laravel Pint, build com Node ARM64 e `git diff --check` passaram.
