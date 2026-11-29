# ADR-002 — Multi-tenancy por `tenant_id` (single database)

- **Status:** Aceito
- **Data:** 2026-11-29

## Contexto

Cada barbearia precisa de isolamento de dados e permissões próprias. Alternativas consideradas:
banco por tenant e pacotes de tenancy com banco separado (ex.: Stancl Tenancy).

## Decisão

Isolamento **por coluna `tenant_id`** em um **banco único**. Implementar contexto (`TenantContext`),
resolução (`TenantResolver`), middleware, scopes (`BelongsToTenant`/`TenantScope`), policies e
validações **no backend**.

- **Não** usar Stancl Tenancy nesta fase.
- Poderão ser usados recursos de tenancy do Filament **apenas como complemento**, nunca como única
  garantia de isolamento.
- Nunca confiar em `tenant_id` vindo do frontend.
- Jobs devem transportar/restaurar o contexto do tenant; sem contexto válido, falhar de forma segura.
- Obrigatórios testes de isolamento com **pelo menos dois tenants**.

## Consequências

- **Positivas:** simples de operar em hospedagem compartilhada; um único conjunto de migrations.
- **Negativas:** risco de vazamento exige disciplina e testes contínuos; índices compostos com
  `tenant_id` tornam-se necessários.
