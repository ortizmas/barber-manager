# TASK-039 — Portal público

## Status

COMPLETED

## Objetivo

Permitir que visitantes consultem horários e façam reservas sem conta, em um portal público por barbearia.

## Dependências

Contexto multi-tenant, cadastros operacionais, disponibilidade, agendamentos e prevenção de conflitos.

## Escopo

Página pública por slug, ativação nas configurações da empresa, consulta por unidade, serviço, profissional e data, e agendamento com nome e telefone.

## Fora do escopo

Envio de confirmação, login de clientes, consulta ou administração de reservas pelo visitante, cancelamento público e pagamentos.

## Regras de negócio

- O portal começa desativado e só atende empresas ativas que o habilitarem.
- A consulta apresenta apenas cadastros ativos e horários oferecidos pelo motor.
- O visitante fornece apenas nome e telefone. É criado um cadastro novo sem inferir a identidade por telefone informado. Cliente e agendamento são gravados em uma única transação.
- O agendamento usa o preço e a duração do serviço no servidor e nasce agendado. A tela informa o resultado sem mostrar dados pessoais ou identificadores de reservas.
- Horários são exibidos no fuso da empresa e persistidos em UTC.

## Segurança e autorização

Rotas públicas resolvem uma empresa ativa e habilitada pelo slug e usam o contexto existente. Seletores são escopados, dados são revalidados no servidor, e a constraint de exclusão impede reservas concorrentes. A consulta e a gravação têm limites de requisições independentes. O formulário usa CSRF.

## Arquivos relevantes

- `routes/web.php`
- `app/Http/Controllers/PublicBookingController.php` e `app/Http/Requests/PublicBookingRequest.php`
- `app/Http/Middleware/ResolvePublicBookingTenant.php`
- `app/Actions/Appointments/BookPublicAppointment.php`
- `app/Services/Availability/FindAvailableSlots.php`
- `resources/views/booking/show.blade.php`
- `database/migrations/2026_11_29_200016_add_public_booking_to_tenants_table.php`

## Critérios de aceitação

- A empresa pode ativar e abrir o próprio portal pelas configurações.
- Qualquer visitante consulta e agenda um horário válido em uma empresa com portal habilitado.
- IDs de outra empresa, dados inválidos e horários ocupados são rejeitados sem cadastro órfão.
- A página é responsiva e usa a identidade visual do projeto.

## Testes obrigatórios

Validar ativação, consulta e gravação por visitante, isolamento com duas empresas, estados inativos, abuso de requisições, horário obsoleto e preservação do contexto.

## Decisões técnicas

O portal usa Blade e a pilha web do Laravel. O motor e a gravação compartilhados têm uma entrada pública explícita com autorização própria. O contexto é restaurado ao fim da requisição.

## Uso

No painel, abra **Configurações da empresa → Agendamento público**, habilite as reservas e salve. O link **Abrir portal** aponta para `/agendar/{slug}`. Para oferecer horários, a empresa precisa de unidade ativa, serviço ativo, profissional ativo vinculado ao serviço e turno ativo para a data consultada.

## Resultado

- `php artisan test --filter='PublicBookingTest|CompanySettingsTest|AppointmentConflictTest|FindAvailableSlotsTest'` passou com 28 testes e 189 asserções no PostgreSQL.
- Laravel Pint, `git diff --check` e compilação dos templates Blade passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 197 testes e 1025 asserções no PostgreSQL.
