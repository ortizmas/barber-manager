# TASK-031 — Horários de trabalho

## Status

COMPLETED

## Objetivo

Gerenciar os turnos semanais dos profissionais por unidade no painel da barbearia.

## Dependências

Cadastro de profissionais, cadastro de unidades, fuso configurável da empresa e contexto de tenant.

## Escopo

Listagem, busca pelo profissional, filtros por unidade, dia e situação, cadastro, edição, inativação e reativação de turnos.

## Fora do escopo

Exceções por data, feriados, bloqueios, cálculo de disponibilidade, agendamentos e exclusão de turnos.

## Regras de negócio

- Cada turno associa um profissional e uma unidade da empresa a um dia da semana, com início e fim.
- Os horários recorrentes são horas locais no fuso da barbearia, sem data ou conversão UTC. Instantes futuros dependerão da data e do fuso.
- O fim deve ser posterior ao início no mesmo dia. Turnos adjacentes são permitidos. Um intervalo para almoço pode ser representado com dois turnos.
- Turnos ativos do mesmo profissional e dia não podem se sobrepor, inclusive entre unidades. A reativação aplica a mesma regra.
- A unidade removida continua identificada no histórico. Novos vínculos exigem unidade não removida. Turnos existentes podem ser inativados mesmo após a remoção da unidade.

## Segurança e autorização

Leitura via `schedules.view` e gestão via `schedules.manage`, com vínculo ativo ao tenant. O backend valida os identificadores. As chaves estrangeiras compostas garantem a associação dentro da mesma empresa.

## Arquivos relevantes

- `app/Actions/WorkSchedules/SaveWorkSchedule.php`
- `app/Models/WorkSchedule.php`, `app/Policies/WorkSchedulePolicy.php` e `app/Enums/Weekday.php`
- `app/Filament/Company/Resources/WorkSchedules/`
- `database/migrations/2026_11_29_200010_create_work_schedules_table.php`
- `tests/Feature/Filament/WorkSchedulePanelTest.php`

## Critérios de aceitação

- Usuários com permissão apropriada podem consultar e gerenciar turnos no painel.
- Horários inválidos e sobreposições de turnos ativos são rejeitados.
- IDs de outra empresa falham no backend e no banco.
- A inativação preserva o turno para consulta.

## Testes obrigatórios

Exercitar o painel e o backend no PostgreSQL com dois tenants, permissões, limites de turnos, conflitos entre unidades, reativação e integridade das chaves compostas.

## Decisões técnicas

Os horários são persistidos como `TIME` e o dia segue a numeração ISO de 1 (segunda) a 7 (domingo). A Action serializa a verificação de sobreposição e a gravação por profissional usando uma transação e bloqueio de linha.

## Resultado

- `php artisan test --filter=WorkSchedulePanelTest` passou com 6 testes e 47 asserções no PostgreSQL.
- `php artisan test` passou com 144 testes e 616 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration dos horários de trabalho foi aplicada ao PostgreSQL local de desenvolvimento.

## Cadastro de escala em lote

Na criação, escolha se o turno se repete semanalmente ou se vale para uma semana ou mês específico. A data de referência identifica o período no calendário, com a semana de segunda a domingo. Marque dias individuais ou use **Segunda a sexta** ou **Todos os dias**.

Turnos com data entram na disponibilidade somente naquela data local. O sistema preserva os turnos semanais cadastrados anteriormente. Se algum horário ativo se sobrepuser a um turno selecionado, a transação desfaz todo o lote.

A migration foi aplicada no PostgreSQL local. Os 28 testes focados passaram com 242 asserções, e o build passou. A suíte completa passou com 346 testes e 2481 asserções no PostgreSQL.
