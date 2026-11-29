# TASK-032 — Bloqueios e indisponibilidades

## Status

COMPLETED

## Objetivo

Registrar exceções de disponibilidade por período no painel da barbearia.

## Dependências

Horários de trabalho, cadastros de profissionais e unidades, permissões de horários e contexto de tenant.

## Escopo

Listar, cadastrar, editar, inativar e reativar bloqueios por intervalo, com filtros por situação, unidade e profissional.

## Fora do escopo

Recorrência de bloqueios, gestão de agendamentos existentes e cálculo de disponibilidade.

## Regras de negócio

- Unidade preenchida sozinha bloqueia a unidade inteira. Profissional preenchido sozinho bloqueia o profissional em todas as unidades. Os dois preenchidos bloqueiam apenas o profissional na unidade selecionada.
- Pelo menos um dos dois alvos é obrigatório. O término deve ser posterior ao início. O período pode abranger vários dias.
- A interface usa o fuso da barbearia. Os instantes são persistidos em UTC. Horários locais inexistentes ou ambíguos em mudanças de fuso são rejeitados.
- O motivo é opcional e limitado a 255 caracteres. Bloqueios começam ativos por padrão. A inativação mantém o registro.
- Bloqueios podem se sobrepor. O cálculo da disponibilidade combinará as exceções ativas.

## Segurança e autorização

`schedules.view` autoriza consulta e `schedules.manage` autoriza gestão. O contexto do servidor determina a empresa. IDs externos são rejeitados pelo backend e por chaves estrangeiras compostas.

## Arquivos relevantes

- `app/Actions/ScheduleBlocks/SaveScheduleBlock.php`
- `app/Models/ScheduleBlock.php` e `app/Policies/ScheduleBlockPolicy.php`
- `app/Filament/Company/Resources/ScheduleBlocks/`
- `database/migrations/2026_11_29_200011_create_schedule_blocks_table.php`
- `tests/Feature/Filament/ScheduleBlockPanelTest.php`

## Critérios de aceitação

- Usuários autorizados podem consultar e gerenciar bloqueios no painel.
- Períodos inválidos e registros sem alvo são rejeitados.
- Um bloqueio editado no fuso da empresa preserva os instantes UTC.
- Identificadores de outra empresa são rejeitados pelo backend e pelo PostgreSQL.

## Testes obrigatórios

Validar painel e backend no PostgreSQL com duas empresas, autorização, manipulação de IDs, intervalos inválidos, conversão de fuso e integridade relacional.

## Decisões técnicas

As duas referências são opcionais individualmente e a constraint exige pelo menos uma. Datas do formulário representam horas locais e são convertidas uma única vez para UTC na Action. A listagem e a edição convertem UTC para o fuso atual da empresa.

## Resultado

- `php artisan test --filter=ScheduleBlockPanelTest` passou com 6 testes e 52 asserções no PostgreSQL.
- `php artisan test` passou com 150 testes e 668 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com Node ARM64 e aviso sobre o pacote opcional `fontaine`.
- A migration foi aplicada ao PostgreSQL local de desenvolvimento.
