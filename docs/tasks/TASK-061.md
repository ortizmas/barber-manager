# TASK-061 — Controle de funcionalidades e limites

## Status

COMPLETED

## Objetivo

Configurar e aplicar funcionalidades e limites administrativos por plano SaaS.

## Dependências

Planos, assinaturas SaaS, autorização de tenant e módulos operacionais.

## Escopo

Bloqueios por plano para portal público, relatórios financeiros, estoque e fidelidade.
Limites de cadastro de unidades, profissionais e usuários. Controle pelo painel Master.

## Fora do escopo

Período de teste, suspensão da empresa, cobrança, migração de dados e troca de plano.

## Regras de negócio

- Planos existentes começam com os quatro módulos permitidos e limites ilimitados.
- A assinatura vigente tem prioridade. Sem vigência, continuam as regras da última assinatura
  iniciada. Assinaturas futuras ou canceladas antes do início não concedem acesso.
- Empresas sem assinatura iniciada conservam o acesso existente. Alterações do plano se aplicam
  às empresas vinculadas sem recalcular o preço contratado.
- Limite vazio significa ilimitado. Zero impede novos cadastros. Contam os registros cadastrados,
  inclusive inativos e unidades arquivadas. Dados existentes podem ser editados após redução do limite.
- Cupons e clube ficam indisponíveis quando fidelidade é bloqueada. Pagamentos comuns preservam
  seu fluxo e deixam de creditar pontos enquanto o módulo estiver bloqueado.

## Segurança e autorização

As funcionalidades complementam as Policies existentes. A configuração exige `plans.manage`
no painel Master. Os limites são verificados no backend dentro de transações com bloqueio por
empresa e tipo de cadastro.

## Arquivos relevantes

- `app/Services/Subscriptions/PlanAccess.php`
- `app/Actions/Plans/SavePlan.php`
- `app/Filament/Resources/Plans/PlanResource.php`
- `database/migrations/2026_12_01_200035_add_access_rules_to_plans.php`
- `tests/Feature/Filament/PlanAccessTest.php`

## Critérios de aceitação

- Configurar as regras por plano e aplicá-las nos endpoints, permissões e operações existentes.
- Respeitar o tenant, preservar o cadastro acima do novo limite e bloquear inclusões concorrentes.

## Testes obrigatórios

Validar funcionalidades, limites, compatibilidade e isolamento entre duas empresas no PostgreSQL.

## Decisões técnicas

O plano mantém as configurações operacionais vigentes. O cadastro serializa a contagem e a
inclusão sem duplicar os dados do tenant nem depender de infraestrutura externa.

## Resultado

Configuração disponível em **Plataforma → Planos SaaS → Funcionalidades e limites**.
A migration foi aplicada no PostgreSQL local.

- Os testes focados passaram com 20 testes e 199 asserções no PostgreSQL.
- `php artisan test -d memory_limit=256M` passou com 299 testes e 1985 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty`, `npm run build` e `git diff --check` passaram.

Durante um teste vigente, quando não há plano aplicável pela vigência, os bloqueios de módulos e os limites de cadastro usam o plano da última assinatura vinculada à empresa. Isso inclui uma assinatura agendada e cancelada antes do início.

### Apresentação de bloqueios

O cadastro do plano separa os módulos bloqueados dos limites de cadastro. As páginas principais de módulos bloqueados exibem uma explicação e um retorno à visão geral. O portal público mostra uma orientação genérica de indisponibilidade e mantém o código HTTP 404.
