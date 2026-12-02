# TASK-079 — Backup e restauração

## Status

COMPLETED

## Objetivo

Disponibilizar um backup verificável do PostgreSQL e validar a restauração sem sobrescrever um banco existente.

## Dependências

PostgreSQL 17, clientes `pg_dump`, `pg_restore`, `psql` e PHP CLI.

## Escopo

Comandos de criação, verificação e restauração do dump, ensaio com dados fictícios e procedimento para arquivos locais e segredos.

## Fora do escopo

Agendamento em produção, contratação de armazenamento e promoção de um banco restaurado.

## Regras de negócio

- O backup é publicado fora do repositório, com arquivo customizado e SHA-256.
- A restauração exige um banco novo e vazio com prefixo `barber_restore_`. O conteúdo é aplicado em uma transação.

## Segurança e autorização

A ferramenta usa a configuração de conexão dos clientes PostgreSQL, permissões privadas nos artefatos e proíbe sobrescrever objetos existentes. O runbook descreve cópia externa criptografada e guarda separada de segredos.

## Arquivos relevantes

- `scripts/postgres-backup`
- `docs/BACKUP_RESTORE.md`

## Critérios de aceitação

Backup inspecionável, checksum validado, dados e constraints recuperados em banco isolado e recusas de arquivo adulterado e destino ocupado.

## Testes obrigatórios

Executar o ensaio em PostgreSQL isolado com migrations reais e dados fictícios, validar recusas e executar a regressão da aplicação.

## Decisões técnicas

Usar um dump lógico no formato customizado e publicar a cópia por renomeação dentro do diretório de destino. O runbook trata os discos locais separadamente para manter o script independente da configuração Laravel.

## Resultado

- Ensaio em instância temporária PostgreSQL 17rc1 disponível localmente, com 51 migrations e dois tenants fictícios. A restauração recompôs as duas empresas, dois clientes e a constraint de conflito entre agendamentos.
- Checksum incorreto, banco fora do padrão de recuperação e tentativa de restaurar novamente em banco ocupado foram recusados. Falha de conexão ao criar o dump não deixou um backup publicado.
- Diretório de backup com modo `0700` e dump com modo `0600`. Arquivamento e extração isolada dos diretórios privado e público validados com arquivos fictícios.
- `bash -n scripts/postgres-backup`, Pint e `git diff --check` passaram. A suíte completa passou com 342 testes e 2439 asserções no PostgreSQL.

A validação do servidor publicado, do agendamento em Cron, da retenção e da cópia externa permanece para a configuração da infraestrutura.
