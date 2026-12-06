# TASK-062 — Período de teste

## Status

COMPLETED

## Objetivo

Aplicar a expiração do período de teste, apresentar a data de término e permitir extensão auditável.

## Dependências

Cadastro e onboarding de empresas, autenticação multi-tenant e assinaturas SaaS.

## Escopo

Prazo padrão configurável, aviso no painel, bloqueio na expiração, liberação por assinatura vigente
e histórico de alterações do prazo no painel Master.

## Fora do escopo

Comunicações automáticas, cobrança, políticas comerciais de conversão e renovação.

## Regras de negócio

- A configuração `TENANT_TRIAL_DAYS` define a duração padrão (14 dias). Zero desativa o teste padrão.
- O teste vence no instante de `trial_ends_at`; a hora é persistida em UTC e exibida no fuso da empresa.
- Após o vencimento, painel e portal público exigem assinatura vigente ou extensão registrada.
- Empresas sem prazo de teste preservam o acesso existente. A situação administrativa da empresa continua exigida.
- Contas Master podem ajustar a data pela edição da empresa. O histórico mantém o prazo anterior, o novo prazo e o responsável.

## Segurança e autorização

O middleware aplica o limite em requisições da empresa, inclusive Livewire. A Policy do portal público
valida o período em navegação e reserva. O gerenciamento continua restrito ao painel Master.

## Arquivos relevantes

- `app/Services/Subscriptions/TenantTrial.php`
- `app/Http/Middleware/EnsureTenantContext.php`
- `app/Actions/Tenants/UpdateTenant.php`
- `app/Filament/Company/Widgets/TrialNotice.php`
- `database/migrations/2026_12_01_200036_create_tenant_trial_changes_table.php`
- `tests/Feature/Filament/TenantTrialTest.php`

## Critérios de aceitação

- Exibir o prazo enquanto o teste estiver ativo.
- Bloquear no vencimento e reabrir mediante assinatura vigente ou extensão.
- Manter o isolamento e preservar o cadastro e os dados após a expiração.

## Testes obrigatórios

Validar o instante de expiração, Livewire, portal público, extensão, assinatura ativa ou futura e isolamento.

## Decisões técnicas

A expiração é avaliada em cada requisição. A situação administrativa não é alterada e a regra
dispensa agendamento ou processamento em segundo plano.

## Resultado

Aviso disponível no painel da barbearia. O prazo pode ser editado em **Master → Plataforma → Empresas**.
A migration de histórico foi aplicada no PostgreSQL local.

- Os testes focados passaram com 22 testes e 99 asserções no PostgreSQL.
- `php artisan test -d memory_limit=256M` passou com 303 testes e 2012 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.

No Master, **Comercialização → Assinaturas SaaS → Ajustar período de teste** permite editar o prazo da empresa na própria lista. A data e hora são exibidas no fuso da barbearia e registradas na auditoria já usada pelo cadastro de empresas.
