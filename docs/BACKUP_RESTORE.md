# Backup e restauração

O procedimento usa os clientes do PostgreSQL e PHP CLI. Em produção, utilize clientes PostgreSQL 17 atualizados e compatíveis com o servidor, sem instalar dependências na aplicação. O dump lógico cobre um banco, incluindo esquema, dados e sequências. Roles e configuração da instância devem ser provisionadas separadamente. [pg_dump — PostgreSQL 17](https://www.postgresql.org/docs/17/app-pgdump.html)

## Backup

1. Prepare um diretório privado, fora do repositório e do document root, em armazenamento criptografado. Restrinja a leitura aos operadores autorizados.
2. Configure `PGHOST`, `PGPORT`, `PGUSER`, `PGDATABASE` e, quando necessário, `PGSSLMODE` e `PGSSLROOTCERT`. Disponibilize a senha ao cliente PostgreSQL em um `PGPASSFILE` privado com modo `0600`. Execute do diretório do projeto.
3. Gere e verifique a cópia.

```bash
backup_dir=$(bash scripts/postgres-backup create /caminho/privado/backups)
bash scripts/postgres-backup verify "$backup_dir"
```

O comando publica um diretório datado depois que o dump e o SHA-256 ficam prontos. Verifique o código de saída e monitore a execução agendada. A soma detecta corrupção, e a seção de restauração exercita a recuperação efetiva.

Para recuperar uma cópia consistente de banco e arquivos, pause as gravações durante a cópia conjunta quando houver arquivos vinculados ao banco. Para os discos locais padrão, arquive `storage/app/private` e `storage/app/public` com permissões restritas e associe a cópia ao mesmo diretório de backup. Registre a versão da aplicação. Guarde `APP_KEY`, credenciais de banco e segredos de integração em cofre separado. A mesma chave é necessária para ler dados cuja criptografia depende dela. Use cópia externa criptografada e registre os responsáveis, a frequência, o prazo de retenção e o objetivo de recuperação antes de agendar o Cron.

```bash
umask 077
tar -C storage/app -czf "$backup_dir/storage-app.tar.gz" private public
php -r 'echo hash_file("sha256", $argv[1]), PHP_EOL;' "$backup_dir/storage-app.tar.gz" > "$backup_dir/storage-app.sha256"
```

## Restauração isolada

1. Selecione um backup gerado sob controle da equipe e confira sua origem. Use um banco novo e vazio com nome `barber_restore_...`, fora do ambiente ativo. Use uma role limitada ao destino, com permissões para criar os objetos requeridos pela aplicação, incluindo as extensões presentes no dump. Uma restauração executa instruções do arquivo de origem. [pg_restore — PostgreSQL 17](https://www.postgresql.org/docs/17/app-pgrestore.html)
2. Configure a conexão do ambiente de recuperação e mantenha Cron, filas, SMTP e integrações externas desativados. A cópia pode conter jobs pendentes e sessões do ambiente de origem.
3. Verifique e restaure. O comando recusa um nome de destino sem o prefixo de recuperação e um destino que já tenha objetos. A aplicação do dump é transacional.

```bash
export PGDATABASE=barber_restore_ensaio
bash scripts/postgres-backup verify /caminho/privado/backups/backup-selecionado
bash scripts/postgres-backup restore /caminho/privado/backups/backup-selecionado
```

4. Quando houver arquivos locais, confira sua soma registrada, liste o arquivo com `tar -tzf` e extraia em um diretório vazio de recuperação. Verifique o conteúdo, os caminhos e as permissões antes de associá-lo à aplicação.
5. No ambiente isolado, use a versão correspondente da aplicação e configure os segredos necessários. Valide migrations, contagens por empresa, vínculos, consultas da Agenda e dos módulos financeiros. Registre a duração, a idade da cópia recuperada e o resultado.
6. Planeje a promoção separadamente. Antes de liberar tráfego, defina o tratamento de sessões e jobs restaurados e valide a troca de destino, backups do ambiente anterior e rollback.

A frequência de Cron, a retenção e a cópia externa dependem da infraestrutura de produção e da política aprovada. Revise acessos e prazos periodicamente.
