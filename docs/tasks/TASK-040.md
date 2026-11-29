# TASK-040 — Confirmação de agendamentos

## Status

COMPLETED

## Objetivo

Confirmar reservas pela Agenda ou por um link individual compartilhado com o cliente.

## Dependências

Calendário administrativo, portal público, contexto de tenant e histórico de situações.

## Escopo

Confirmação manual por operador autorizado, geração de link na Agenda, confirmação pública e histórico da transição.

## Fora do escopo

Envio automático de links, notificações, lembretes e confirmação pelo WhatsApp.

## Regras de negócio

- Uma reserva agendada pode ser confirmada antes do início. A confirmação mantém a ocupação do horário.
- O link expira no menor prazo entre 48 horas e o início do agendamento. Gerar outro link substitui o anterior.
- Reagendar invalida o link anterior. Reservas em atendimento, concluídas, canceladas ou marcadas como ausência não aceitam confirmação.
- O link válido pode mostrar a confirmação já realizada sem repetir a gravação. Abrir a página não confirma a reserva. A confirmação pública depende de POST com CSRF.
- O histórico registra operador na confirmação manual. Na confirmação por link, o operador fica nulo para indicar visitante sem conta.

## Segurança e autorização

A operação na Agenda exige `appointments.manage`. O link usa token aleatório com hash no banco, resolução por empresa ativa e validação do agendamento no contexto do tenant. A página pública não exibe contatos do cliente. A gravação bloqueia a linha do agendamento e revalida o token.

## Arquivos relevantes

- `app/Actions/Appointments/IssueAppointmentConfirmation.php`
- `app/Actions/Appointments/ChangeAppointmentStatus.php`
- `app/Http/Controllers/AppointmentConfirmationController.php`
- `app/Filament/Company/Pages/AppointmentCalendar.php`
- `resources/views/booking/confirm.blade.php`
- `database/migrations/2026_11_29_200017_add_appointment_confirmation_fields.php`

## Critérios de aceitação

- A equipe pode confirmar e gerar link apenas para reservas elegíveis da empresa.
- Um cliente pode confirmar com um link válido sem login, com histórico gravado.
- Links vencidos, trocados, adulterados ou de outra empresa são rejeitados.
- Reagendar mantém a reserva agendada e invalida o link anterior.

## Testes obrigatórios

Validar ações da Agenda, confirmação pública, expiração, idempotência, invariantes do estado, revalidação após reagendamento, CSRF, autorização e isolamento no PostgreSQL.

## Decisões técnicas

O banco guarda SHA-256 do token e carimbo UTC de expiração. A rota pública é independente da ativação de novas reservas públicas. Uma restrição no histórico permite operador nulo apenas para confirmação de reserva agendada.

## Uso

Na **Agenda**, clique em **Confirmar** para realizar a confirmação como operador. Use **Gerar link** para disponibilizar uma confirmação individual ao cliente. A página do link mostra unidade, serviço, profissional e horário local.

A reversão da migration exige tratamento prévio do histórico de confirmações por visitantes, pois esses registros não possuem operador autenticado. O PostgreSQL preserva os registros caso a restrição anterior não possa ser restaurada.

## Resultado

- `php artisan test --filter='AppointmentConfirmationTest|AppointmentCalendarTest|ChangeAppointmentStatusTest|PublicBookingTest'` passou com 32 testes e 309 asserções no PostgreSQL.
- Laravel Pint, `git diff --check` e compilação dos templates Blade passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 203 testes e 1081 asserções no PostgreSQL.
