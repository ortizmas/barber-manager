# TASK-058 — Clube de assinatura da barbearia

## Status

COMPLETED

## Objetivo

Administrar planos mensais da barbearia, registrar ciclos pagos de clientes e consumir atendimentos incluídos.

## Dependências

Clientes, serviços, Agenda, financeiro, caixa e autorização de fidelidade.

## Escopo

Planos com mensalidade, um serviço e franquia de atendimentos por ciclo. Adesão e renovação manual
após pagamento. Uso da franquia na Agenda e consulta dos ciclos e atendimentos restantes.

## Fora do escopo

Cobrança recorrente por gateway, reembolso, reserva antecipada, transferência de franquia, comissão
ou pontos sobre atendimentos cobertos e assinaturas SaaS da plataforma.

## Regras de negócio

- Um cliente pode ter um ciclo por vez. O ciclo começa na data do pagamento e expira na mesma data
  do mês seguinte ou no último dia daquele mês, se o dia não existir. O dia de expiração já fica fora do ciclo.
- Após a expiração é possível registrar novo ciclo. Nome, serviço, franquia e valor do ciclo pago são preservados.
- Dinheiro exige caixa aberto na unidade do recebimento.
- Um atendimento concluído, ainda sem pagamento, pode consumir uma visita se o serviço e a data local
  corresponderem ao ciclo do cliente. O uso impede pagamento separado e duplicação.

## Segurança e autorização

Planos exigem `loyalty.manage`. Ciclos exigem também acesso financeiro e, para efetivar o pagamento,
permissão de gestão financeira. O uso na Agenda exige a mesma permissão de pagamento do atendimento.
FKs compostas isolam as relações e locks serializam ciclos e consumo.

## Arquivos relevantes

- `app/Actions/Club/`
- `app/Filament/Company/Resources/ClubPlans/` e `ClubCycles/`
- `database/migrations/2026_12_01_200032_create_club_tables.php`
- `tests/Feature/Filament/ClubPanelTest.php`

## Critérios de aceitação

- Cadastrar planos e registrar mensalidades e renovações.
- Consultar vigência e franquia. Consumir somente atendimentos elegíveis.
- Bloquear duplicação, cobrança separada do atendimento coberto e acesso entre empresas.

## Testes obrigatórios

Validar fluxo do painel, caixa, ciclo mensal, franquia, repetição, integridade e isolamento em PostgreSQL.

## Decisões técnicas

Renovações são registradas como novos ciclos. A mensalidade usa os lançamentos financeiros
existentes. Atendimentos cobertos geram histórico de uso da franquia, sem novo lançamento.

## Resultado

O clube está disponível em **Fidelidade → Planos do clube** e **Fidelidade → Assinantes do clube**.
A franquia é registrada pela Agenda. A migration foi aplicada no PostgreSQL local.

- Os testes focados de clube, Agenda e pagamentos passaram com 23 testes e 209 asserções.
- `php artisan test -d memory_limit=256M` passou com 288 testes e 1867 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.
