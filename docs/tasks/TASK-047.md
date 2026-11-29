# TASK-047 — Pagamentos de atendimentos

## Status

COMPLETED

## Objetivo

Registrar o recebimento de atendimentos concluídos e integrá-lo ao financeiro e ao caixa.

## Dependências

Agenda, métodos de pagamento, receitas e despesas e sessões de caixa.

## Escopo

Registro do recebimento integral pela Agenda, indicação de pagamento e vínculo com a receita.

## Fora do escopo

Pagamento parcial, divisão entre métodos, descontos, cobranças externas e estorno de pagamento.

## Regras de negócio

- Apenas atendimento concluído com preço positivo pode receber pagamento. Atendimentos gratuitos são identificados como sem cobrança.
- Valor, moeda e unidade vêm do agendamento. Categoria ativa de receita e método ativo são selecionados pelo operador. A data do recebimento é a data local corrente.
- Recebimento em dinheiro exige caixa aberto na unidade e na moeda do atendimento.
- Cada atendimento pode gerar uma única receita de pagamento. A gravação é protegida por bloqueio de linha e unicidade.
- A receita de pagamento permanece vinculada ao atendimento e não aceita cancelamento avulso.

## Segurança e autorização

O operador precisa de `appointments.view` e `cashier.manage`. A consulta e as gravações usam o contexto da empresa. Os vínculos são protegidos por chaves compostas.

## Arquivos relevantes

- `app/Actions/FinancialEntries/RecordFinancialEntry.php`
- `app/Filament/Company/Pages/AppointmentCalendar.php` e sua view
- `database/migrations/2026_11_29_200023_link_appointment_payments_to_entries.php`
- `tests/Feature/Filament/AppointmentPaymentTest.php`

## Critérios de aceitação

- Operador autorizado registra pagamento pela Agenda e vê o atendimento como pago.
- A receita conserva valor e moeda do agendamento e aparece no caixa quando recebida em dinheiro.
- Pagamentos repetidos, vínculos externos e estados inválidos são rejeitados sem duplicar receita.

## Testes obrigatórios

Validar o fluxo Livewire, estado do atendimento, preço, moeda, métodos, caixa, isolamento e prevenção de duplicidade no PostgreSQL.

## Decisões técnicas

A receita representa o pagamento e guarda uma referência única ao agendamento. O fluxo compartilha a gravação financeira existente.

## Resultado

- Testes focados de pagamentos, agenda, caixa e financeiro passaram com 32 testes e 256 asserções no PostgreSQL.
- Laravel Pint, `git diff --check` e compilação Blade passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
- `php artisan test` passou com 240 testes e 1373 asserções no PostgreSQL.
