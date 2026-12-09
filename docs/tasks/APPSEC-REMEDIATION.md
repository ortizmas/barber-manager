# Correções da auditoria de segurança

## Status

PENDING_VALIDATION

## Objetivo

Corrigir os achados SEC-01 a SEC-06 do código e preparar a validação dos controles que dependem de infraestrutura.

## Escopo e regras

- SEC-01 exige perfil Master explícito em contas globais. A restrição do PostgreSQL impede exclusão definitiva de empresa com contas vinculadas.
- SEC-02 fornece pré-verificação de ambiente e privilégios, com orientação para roles de execução e migração separadas.
- SEC-03 exige MFA por aplicativo no painel Master em produção (opcional por conta nos demais ambientes, ativada na página de perfil, ou obrigatória com `MASTER_MFA_REQUIRED=true`), armazena os segredos criptografados e exige senha atual com limitação de tentativas no início do suporte.
- SEC-04 liga o histórico de alteração de situação de agendamento e as exportações à sessão de suporte, preservando a conta assistida e permitindo atribuir o Master.
- SEC-05 aplica prazo padrão de 120 minutos a novas reservas do portal e limita a três pendências por telefone normalizado e empresa. A empresa pode ajustar o prazo. A cota usa o PostgreSQL para serializar reservas do mesmo contato.
- SEC-06 acrescenta cabeçalhos e controles de host e sessão no Laravel. A redação dos logs de infraestrutura segue o modelo em `docs/INFRASTRUCTURE.md`.

## Fora do escopo

Deploy, alteração de contas do PostgreSQL em uso, configuração efetiva de proxies e logs externos, expiração retroativa de reservas, verificação de posse do telefone por integração externa.

## Segurança e autorização

O tenant é definido no backend. As FKs da auditoria exigem que a sessão de suporte pertença ao mesmo tenant do evento. As permissões da conta assistida continuam valendo. Os tokens de MFA e códigos de recuperação ficam ocultos da serialização. Os cabeçalhos restritivos específicos de respostas são preservados.

## Arquivos relevantes

- `app/Models/User.php`, `app/Policies` e `app/Providers/Filament/AdminPanelProvider.php`.
- `app/Services/Support/CompanySupport.php`, `app/Services/Reports/ExportReportCsv.php` e `app/Actions/Appointments`.
- `app/Console/Commands/CheckProductionSecurity.php`, `app/Http/Middleware/SecurityHeaders.php`, `bootstrap/app.php` e `config/security.php`.
- `database/migrations/2026_12_07_200053_add_security_audit_and_booking_controls.php`.

## Critérios e testes

Confirmar que contas desvinculadas não ganham acesso ao Master, que uma conta Master cadastrada em MFA precisa do segundo fator, que a senha atual é exigida no suporte, que o histórico identifica a sessão de suporte e que formatos equivalentes do mesmo telefone compartilham a cota. Executar a suíte de regressão no PostgreSQL.

## Decisões técnicas e operação

Executar a migração antes de publicar a versão e configurar a MFA das contas legítimas do Master. Testar o acesso em homologação antes da abertura ao público. O comando `security:check-production` acusa configuração inadequada sem alterar dados. Redação de logs e privilégios efetivos do banco dependem da configuração do ambiente.

## Resultado

Código e migração validados no PostgreSQL local. Os testes focados passaram com 33 testes e 87 asserções. A suíte completa passou com 376 testes e 2.778 asserções. Build, Pint e checagem do diff passaram. A pré-verificação retornou falha esperada no ambiente local, incluindo a conta PostgreSQL com privilégios administrativos.

A validação operacional de uma conta de execução com privilégios mínimos e da redação dos logs permanece pendente. Nenhum deploy foi executado.
