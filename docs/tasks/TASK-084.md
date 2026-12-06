# TASK-084 — Reserva provisória e prazo por empresa

## Status

COMPLETED

## Objetivo

Permitir que a empresa configure um prazo para confirmar novas reservas feitas pelo portal.

## Dependências

TASK-039 (portal público), TASK-040 (confirmação) e o controle de conflitos de agendamento.

## Escopo

- Configurar o prazo em **Empresa → Configurações da empresa → Agendamento público**.
- Registrar o vencimento em UTC e mostrar **Aguardando confirmação** com o prazo no fuso da barbearia após a reserva.
- Manter a ocupação do horário enquanto aguarda a confirmação e impedir novas confirmações a partir do vencimento.

## Fora do escopo

Adequação do link e do compartilhamento pela Agenda na TASK-085. Expiração automática, histórico de expiração e liberação do horário na TASK-086.

## Regras de negócio

O campo vazio desativa o prazo. O valor aceita de 1 a 10.080 minutos e vale apenas para novas reservas do portal. O vencimento é o menor valor entre o prazo escolhido e um minuto antes do atendimento. Reagendamentos pela equipe preservam o prazo de uma reserva pendente quando possível e o antecipam caso o novo horário exija. Uma reserva já confirmada e reagendada pela equipe volta ao fluxo administrativo. Os agendamentos administrativos e os registros anteriores mantêm o fluxo vigente.

## Segurança e autorização

A configuração usa a autorização de configurações da empresa. O portal calcula o prazo no backend usando a empresa da rota e o horário disponível. A confirmação usa o prazo persistido, e o PostgreSQL garante que o vencimento fica antes do início do atendimento.

## Arquivos relevantes

- `app/Filament/Pages/CompanySettings.php`
- `app/Actions/Appointments/BookPublicAppointment.php`
- `app/Models/Appointment.php`
- `resources/views/booking/show.blade.php`
- `tests/Feature/Booking/PublicBookingTest.php`
- `tests/Feature/Filament/CompanySettingsTest.php`

## Critérios de aceitação

- Uma empresa autorizada pode salvar ou deixar em branco o prazo.
- Um agendamento público configurado apresenta seu vencimento em horário local e impede outra reserva concorrente.
- A confirmação é válida somente antes do vencimento.
- A configuração e os dados de outras empresas ficam isolados.

## Testes obrigatórios

Validar configuração, autorização, dois tenants, campo inválido, tentativa de enviar prazo pelo portal, prazo em UTC, apresentação em horário local, limite pelo início do atendimento e conflito de horário.

## Decisões técnicas

A coluna anulável diferencia reservas com prazo. O estado persistido continua `scheduled` para reaproveitar o controle de ocupação e as transições. A ativação por empresa é explícita, pois a liberação automática será entregue na TASK-086.

## Resultado

- Migração aditiva aplicada ao banco de desenvolvimento local.
- A suíte completa passou no PostgreSQL com 359 testes e 2.623 asserções. A validação final direcionada, incluindo os casos de link e reagendamento, passou com 25 testes e 277 asserções.
- Laravel Pint, build com Node ARM64 e `git diff --check` passaram.
