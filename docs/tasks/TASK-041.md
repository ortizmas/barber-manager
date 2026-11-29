# TASK-041 — Testes de concorrência

## Status

COMPLETED

## Objetivo

Validar as operações concorrentes da agenda em conexões PostgreSQL independentes.

## Dependências

Prevenção de conflitos, reserva pública, reagendamento, cancelamento e confirmação.

## Escopo

Testes de integração concorrentes sobre as Actions existentes, com coordenação explícita das transações e verificação do estado final.

## Fora do escopo

Alterações funcionais na agenda, testes de carga e validação em banco de produção.

## Regras de negócio

- Uma reserva ocupante impede outra reserva sobreposta para o profissional.
- Uma tentativa pública que perde a disputa não deixa cliente órfão.
- Reagendamento rejeitado preserva o intervalo e o histórico originais.
- Confirmações repetidas são idempotentes. Cancelamento confirmado primeiro impede a confirmação concorrente.
- Operações independentes de empresas diferentes podem avançar simultaneamente.

## Segurança e autorização

Os processos usam somente o banco de testes, com credenciais herdadas pela entrada padrão. Seeds e autorizações reais exercitam as Actions. Os dados temporários são rastreados pelo tenant de teste e removidos ao fim de cada cenário.

## Arquivos relevantes

- `tests/Feature/Appointments/AppointmentConcurrencyTest.php`
- `tests/Support/AppointmentRaceProcess.php`
- `tests/Support/appointment-race-worker.php`

## Critérios de aceitação

- Dois processos chegam à tentativa de gravação após a revalidação da disponibilidade.
- Os casos que disputam o mesmo recurso demonstram espera real no PostgreSQL e verificam o resultado após o commit.
- O teste verifica efeitos persistidos e a ausência de efeitos parciais depois de uma tentativa rejeitada.
- A suíte é executável de forma isolada e junto com os demais testes.

## Testes obrigatórios

- Reserva administrativa contra pública no mesmo horário.
- Dois reagendamentos para o mesmo intervalo.
- Duas confirmações por link para a mesma reserva.
- Cancelamento concorrente com confirmação.
- Reservas simultâneas independentes em empresas diferentes.

## Decisões técnicas

Processos PHP separados executam as Actions com dois backends PostgreSQL. Barreiras pela entrada e saída padrão ordenam as etapas. `pg_blocking_pids` confirma a espera antes de liberar o primeiro commit. O teste usa limites de tempo para falhar caso o progresso esperado não ocorra.

## Execução

```bash
php artisan test --group=concurrency
```

O grupo usa o banco `barber_manager_test` ou sua variante de testes paralelos. Usa as mesmas credenciais configuradas para os demais testes e executa os cenários sem dependências adicionais.

## Resultado

- `php artisan test --group=concurrency` passou em três execuções consecutivas, com 5 testes e 29 asserções por execução no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- Build frontend não aplicável.
- `php artisan test` passou com 208 testes e 1110 asserções no PostgreSQL.
