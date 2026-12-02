# TASK-077 — Testes completos

## Status

COMPLETED

## Objetivo

Executar a regressão completa antes da publicação, conferir a independência entre testes e proteger bancos fora do ambiente de testes.

## Dependências

Suítes Unit e Feature, PHP 8.5, PostgreSQL de testes com o driver `pdo_pgsql` e subprocessos disponíveis para os testes de concorrência.

## Escopo

Suíte completa em ordem padrão e aleatória, validação do ambiente e registro dos cenários críticos.

## Fora do escopo

Validação real de Stripe, SMTP ou WhatsApp e a revisão de responsividade da TASK-078.

## Regras de negócio

- Antes de inicializar traits de teste que possam preparar o esquema, a classe base exige ambiente `testing`, driver PostgreSQL e nome de banco `barber_manager_test` ou sufixo de teste paralelo compatível com os testes de concorrência.
- As execuções padrão e aleatória usam o mesmo banco de testes, em sequência.

## Segurança e autorização

O teste negativo usa nome fictício e comprova a recusa antes das migrations. A suíte revalida autorização no backend, isolamento em GET e Livewire, proteção dos fluxos públicos e verificação local do webhook Stripe.

## Arquivos relevantes

- `tests/TestCase.php`
- `phpunit.xml`
- `tests/Feature/Appointments/AppointmentConcurrencyTest.php`
- `tests/Feature/Inventory/StockBalanceConcurrencyTest.php`
- `tests/Feature/Payments/StripeWebhookTest.php`

## Critérios de aceitação

Suíte completa executada sem erros nas duas ordens, proteção de banco validada com um alvo fictício e pendências externas registradas.

## Testes obrigatórios

| Área | Cenários exercitados |
|---|---|
| Autenticação e tenancy | Convites, acesso aos painéis e policies, isolamento de registros e de ações Livewire. |
| Agenda e estoque | Disponibilidade, agendamentos concorrentes, movimentações concorrentes e proteção contra saldo insuficiente. |
| Financeiro e cobrança | Caixa, comissões, pagamentos, assinaturas, checkout simulado, assinatura e idempotência do webhook. |
| Privacidade e integrações | Dados da reserva, autorizações e revogações de contato, fila, e-mail em memória e link manual de WhatsApp. |
| Relatórios | Filtros, autorização, CSV, auditoria e consultas dos dashboards. |

## Decisões técnicas

A proteção usa a configuração resolvida pelo Laravel, antes dos hooks das traits. A execução aleatória tem semente fixa para reprodução. O relatório registra resultados de execução e inventário de cenários. O runtime local não tem driver de cobertura de código para porcentagens por linha.

## Resultado

- `php artisan test --list-suites` listou 334 testes Feature e 8 Unit.
- `php artisan test -d memory_limit=256M` passou com 342 testes e 2439 asserções no PostgreSQL.
- O teste negativo com `DB_DATABASE=barber_manager_invalid_test_target` foi recusado pela proteção antes da preparação do banco.
- `composer check-platform-reqs`, Pint, build e `git diff --check` passaram.
- `php artisan test -d memory_limit=256M --order-by=random --random-order-seed=77076` passou com 342 testes e 2439 asserções no PostgreSQL.

TASK-064 e TASK-065 continuam aguardando validação no sandbox Stripe.
