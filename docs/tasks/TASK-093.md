# TASK-093 — Cadastro self-service de empresa com período de teste

## Status

COMPLETED

## Objetivo

Permitir que uma barbearia crie a própria conta com trial, sem depender do Master.

## Dependências

TASK-021 (`OnboardTenant`), TASK-062 (trial) e TASK-092.

## Escopo

- Página pública de cadastro com dados da empresa, CNPJ e proprietário.
- Reutilizar `OnboardTenant` e o trial configurado.
- Verificação do e-mail do proprietário antes do primeiro acesso.
- Chave de configuração para ligar ou desligar o cadastro público.

## Fora do escopo

Cobrança no cadastro (o trial vem primeiro) e escolha de plano pago no ato.

## Regras de negócio

CNPJ válido e único. Slug gerado pelas regras existentes. A empresa nasce em trial com o plano padrão.

## Segurança e autorização

Rate limiting e CSRF no envio, validação no backend, sem enumeração de e-mails ou CNPJs já cadastrados nas mensagens de erro.

## Arquivos relevantes

- `app/Actions/Tenants/OnboardTenant.php`
- `app/Services/Subscriptions/TenantTrial.php`
- `routes/web.php`
- `app/Actions/Tenants/RegisterTenant.php`
- `app/Http/Controllers/TenantSignupController.php`
- `app/Http/Requests/TenantSignupRequest.php`
- `resources/views/signup/create.blade.php`
- `config/tenant.php` (`self_signup.enabled`)
- `tests/Feature/Tenancy/TenantSignupTest.php`

## Critérios de aceitação

- Uma empresa nova consegue se cadastrar, confirmar o e-mail e entrar no painel em trial.
- Com a chave desligada, a rota responde 404.

## Testes obrigatórios

Cadastro válido, CNPJ inválido e repetido, limite de tentativas, e-mail não verificado e isolamento da nova empresa.

## Decisões técnicas

- **Verificação do e-mail pelo convite.** O cadastro não pede senha. `OnboardTenant` cria o responsável com senha aleatória e envia o convite já existente. O link assinado confirma o e-mail (`email_verified_at`) e define a senha, então não há acesso antes da verificação.
- **Sem enumeração.** A validação só aponta erros de formato. CNPJ (inclusive de empresa excluída) ou e-mail já cadastrados recebem a mesma tela "Confira o seu e-mail", sem criar nada nem enviar e-mail. Cadastros simultâneos com o mesmo dado caem na restrição única do banco e recebem a mesma resposta.
- **Plano padrão.** O projeto não tem plano padrão cadastrado. A empresa nasce em teste sem assinatura, como no cadastro feito pelo Master, e acessa todos os módulos durante o teste. Ao fim do prazo, o bloqueio da TASK-062 vale normalmente até haver assinatura vigente.
- **Chave desligada por padrão.** `TENANT_SELF_SIGNUP_ENABLED` vem `false` no `.env.example` e `true` no `.env.docker.example`. A página também fica em 404 se `TENANT_TRIAL_DAYS` for 0, para não criar empresas sem prazo.
- **Limite de tentativas.** `POST /cadastro`: 5 por IP a cada 10 minutos. `GET /cadastro`: 60 por minuto.

## Resultado

`/cadastro` cria empresa, unidade principal e responsável em teste e envia o convite. A página inicial mostra "Testar grátis" quando o cadastro está ligado e exibe a mensagem de senha definida ao voltar do convite.

- `php artisan test tests/Feature/Tenancy/TenantSignupTest.php`: 11 testes, 86 asserções (cadastro válido, verificação do e-mail e entrada no painel, fim do teste, CNPJ inválido, CNPJ e e-mail repetidos, empresa excluída, limite de tentativas, chave desligada, link na página inicial e isolamento entre empresas).
- `php artisan test`: 417 testes, 3090 asserções, no PostgreSQL.
- `./vendor/bin/pint --dirty` e `npm run build` passaram.
- Formulário conferido no navegador em desktop e em celular de 375 px, com o erro de CNPJ inválido.

Pendente fora do código: ligar a chave em produção depois que o SMTP da TASK-080 estiver configurado, senão o convite não chega. A escolha e o pagamento do plano pelo próprio cliente ao fim do teste continuam fora do escopo; hoje a assinatura é criada pelo Master.

## Origem

Revisão de escopo de 2026-12-08.
