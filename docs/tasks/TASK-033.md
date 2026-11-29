# TASK-033 — Motor de disponibilidade

## Status

COMPLETED

## Objetivo

Calcular horários disponíveis para um serviço em uma unidade e data local da barbearia.

## Dependências

Serviços e profissionais ativos, vínculos entre eles, turnos semanais, bloqueios, fuso e contexto da empresa.

## Escopo

Serviço de backend para consultar uma data por vez, com profissional opcional e retorno de início e fim em UTC para cada profissional elegível.

## Fora do escopo

Interface de consulta, endpoint público, agendamentos, reservas e garantia de disponibilidade após a consulta. A consideração de agendamentos existentes depende da modelagem futura.

## Regras de negócio

- Unidade, serviço e profissional devem estar ativos. O profissional precisa estar vinculado ao serviço e ter turno ativo na unidade e no dia da semana consultados.
- Os inícios seguem uma grade de 15 minutos a partir do início de cada período contínuo de trabalho. A duração do serviço deve caber por completo no período. Turnos adjacentes na mesma unidade formam um período contínuo.
- Inícios anteriores ao momento da consulta são descartados.
- Bloqueios ativos de unidade, de profissional em todas as unidades ou de profissional na unidade consultada eliminam qualquer horário com interseção. Limites iguais são permitidos.
- Turnos recorrentes usam o fuso da empresa. Um turno com limite local inexistente ou ambíguo é ignorado naquela data. Turnos que atravessam uma mudança de fuso usam duração real em UTC.
- Resultados são ordenados por início e identificador do profissional.

## Segurança e autorização

A consulta exige contexto ativo e `schedules.view`. Identificadores são resolvidos através do escopo global de tenant. Consultas com identificadores indisponíveis ou externos produzem uma lista vazia.

## Arquivos relevantes

- `app/Services/Availability/FindAvailableSlots.php`
- `app/Support/LocalDateTime.php`
- `app/Actions/ScheduleBlocks/SaveScheduleBlock.php`
- `tests/Feature/Availability/FindAvailableSlotsTest.php`

## Critérios de aceitação

- A consulta devolve opções válidas para a duração do serviço e para os profissionais elegíveis, sem incluir horários passados.
- Turnos, bloqueios, status e relacionamentos são considerados no fuso e na empresa corretos.
- Resultados têm limites claros e não expõem dados de outra empresa.

## Testes obrigatórios

Validar no PostgreSQL a duração, transições entre turnos, todos os escopos de bloqueio, elegibilidade, limites temporais, fuso, autorização e isolamento com dois tenants.

## Decisões técnicas

A entrada é uma data local ISO `AAAA-MM-DD` e identificadores de unidade e serviço, com identificação opcional do profissional. O serviço consulta turnos e bloqueios em conjuntos e retorna uma lista de `professional_id`, `starts_at` e `ends_at`, com datas `CarbonImmutable` em UTC.

## Uso

Com o usuário autorizado e o contexto da empresa já resolvidos:

```php
$slots = app(\App\Services\Availability\FindAvailableSlots::class)->handle(
    branchId: $branchId,
    serviceId: $serviceId,
    date: '2026-12-07',
    professionalId: $professionalId,
);
```

O argumento `professionalId` pode ser omitido para consultar todos os profissionais elegíveis. A data é interpretada no fuso da empresa, e a resposta usa UTC.

## Resultado

- `php artisan test --filter='FindAvailableSlotsTest|ScheduleBlockPanelTest'` passou com 15 testes e 73 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- Build frontend não aplicável.
- `php artisan test` passou com 159 testes e 689 asserções no PostgreSQL.
