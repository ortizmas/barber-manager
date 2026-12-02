# TASK-074 — Auditoria de segurança

## Status

COMPLETED

## Objetivo

Revisar os controles de segurança do código e das dependências antes da implantação, corrigir os pontos encontrados e registrar as verificações que dependem do ambiente publicado.

## Dependências

Controles de autenticação e tenancy, portal público, integração Stripe e exportações.

## Escopo

Revisão estática de rotas, autenticação, isolamento Multi-Tenant, superfícies públicas, consultas de relatórios, arquivos rastreados e dependências. Testes defensivos no PostgreSQL local.

## Fora do escopo

Teste ativo em produção, uso de credenciais reais, validação externa Stripe e a revisão de LGPD da TASK-075.

## Regras de negócio

- O convite só é aceito para proprietário ativo de empresa ativa, com assinatura e token válidos.
- A definição de senha e o consumo do token ocorrem na mesma transação, com validação após o bloqueio da linha do usuário.
- A página do convite impede cache, envio de referenciador e incorporação em iframe. A aceitação rotaciona o token de login persistente.
- Notificações de convite enfileiradas a partir desta alteração usam o payload criptografado do Laravel.

## Segurança e autorização

| Área | Resultado da revisão |
|---|---|
| Convites | Corrigidos o consumo fora do bloqueio e a gravação do token em texto legível na fila. Reforçados a verificação de conta e empresa ativas e os cabeçalhos da página sensível. |
| Painéis e Livewire | Revisados o contexto persistente, o escopo de tenant, as policies de operação e os acessos globais explícitos do Master. |
| Portal e exportações | Revisadas a proteção CSRF nas operações POST, a limitação de requisições, a validação de identificadores e as respostas sem cache. |
| Stripe | Revisadas a assinatura sobre o corpo bruto, a janela do timestamp, a validação de ambiente e a deduplicação por evento. |
| Dependências | Composer e npm responderam sem advisories para as versões auditadas. Os requisitos PHP de produção passaram no runtime local. |
| Arquivos e SQL | A busca nos arquivos rastreados não encontrou os padrões pesquisados de chave Stripe live ou chave privada. Revisadas as consultas SQL brutas identificadas e o document root previsto. |

## Arquivos relevantes

- `app/Http/Controllers/Auth/AcceptInvitationController.php`
- `app/Notifications/TenantOwnerInvitation.php`
- `tests/Feature/Auth/AcceptInvitationTest.php`
- `bootstrap/app.php`, `routes/web.php` e `app/Http/Middleware/EnsureTenantContext.php`

## Critérios de aceitação

As correções têm teste no PostgreSQL, as fronteiras revisadas têm cobertura de regressão e o relatório distingue a validação local da verificação no ambiente publicado.

## Testes obrigatórios

Validar cabeçalhos, recusa de reutilização, bloqueio de conta e empresa inativas, criptografia real no driver de banco, isolamento de tenant, relatórios, portal e integridade do processamento local de webhooks.

## Decisões técnicas

Usar o bloqueio de linha do PostgreSQL e a criptografia nativa das notificações Laravel. A mudança não reescreve payloads enfileirados por versões anteriores. Nenhuma dependência foi atualizada.

## Resultado

- `composer audit --locked --format=json` e `npm audit --json` terminaram sem avisos de vulnerabilidade.
- `composer check-platform-reqs --no-dev` passou com PHP 8.5.8 no ambiente local.
- Testes focados no PostgreSQL passaram com 66 testes e 476 asserções. A suíte completa passou com 341 testes e 2420 asserções. Pint e `git diff --check` também passaram.

No ambiente publicado ainda é necessário verificar HTTPS, cookie de sessão seguro, ausência de debug, acesso externo limitado a `public/` configuração efetiva dos segredos e exclusão de tokens da retenção dos logs de acesso. A entrega externa dos webhooks e o checkout Stripe continuam pendentes nas TASK-064 e TASK-065.
