# TASK-025 — Configurações da empresa

## Status

COMPLETED

## Objetivo

Permitir que usuários autorizados consultem e atualizem os dados da própria empresa no painel da barbearia.

## Dependências

Painel da barbearia (TASK-023), contexto de tenant, permissão `settings.manage` e Action `UpdateTenant` (TASK-020).

## Escopo

Página no menu da empresa com edição de nome, CNPJ, e-mail, telefone, fuso horário, moeda e cores primária e secundária.

## Fora do escopo

Alteração de identificadores, slug, situação, trial, upload de logotipo, aplicação das cores no tema, unidades e assinatura.

## Regras de negócio

- Nome, fuso horário e moeda são obrigatórios. O fuso usa identificador válido e a moeda usa um código de três letras, normalizado para maiúsculas.
- CNPJ é opcional, validado e normalizado. A unicidade segue a restrição global do cadastro de empresas.
- Contatos e cores são opcionais. Cores usam hexadecimal de seis dígitos.

## Segurança e autorização

O carregamento exige o contexto de tenant resolvido pelo middleware. A policy exige usuário e empresa ativos, vínculo com a empresa e `settings.manage`. O perfil nativo do Filament mantém o registro bloqueado no Livewire e verifica a autorização durante a hidratação. A gravação revalida a policy e envia somente os campos editáveis à Action.

## Arquivos relevantes

- `app/Filament/Pages/CompanySettings.php`
- `app/Providers/Filament/AppPanelProvider.php`
- `app/Policies/TenantPolicy.php`
- `tests/Feature/Filament/CompanySettingsTest.php`

## Critérios de aceitação

- Abrir a página no painel da própria empresa e carregar os dados cadastrados.
- Salvar alterações válidas, com feedback e normalização pela Action.
- Exibir erros de validação sem gravar os dados rejeitados.
- Bloquear acesso entre empresas e alterações sem permissão, inclusive durante requisições Livewire.

## Testes obrigatórios

Gravação via rota e Livewire, ausência e revogação de permissão, acesso entre dois tenants, identificadores e campos administrativos no payload, validação dos dados e CNPJ duplicado.

## Decisões técnicas

Usar o perfil nativo de tenant do Filament e a tabela `tenants` existente. A página fica disponível em `/painel/{tenant:slug}/configuracoes`.

## Resultado

- `php artisan test --filter=CompanySettingsTest` passou com 4 testes e 21 asserções no PostgreSQL.
- `php artisan test` passou com 111 testes e 335 asserções no PostgreSQL.
- `./vendor/bin/pint --dirty` e `git diff --check` passaram.
- `npm run build` passou com o Node ARM64 do Homebrew. O Node x64 padrão falhou por incompatibilidade com as dependências nativas instaladas. O Vite emitiu um aviso sobre a dependência opcional `fontaine`.
