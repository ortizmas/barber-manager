# ADR-006 — Hospedagem de produção: VPS no Brasil com Coolify e Docker

- **Status:** Aceito em 2026-12-09 pelo responsável pelo produto
- **Data:** 2026-12-08 (revisado em 2026-12-09: Coolify no lugar do Forge)
- **Substitui:** a escolha de provedor do [ADR-004](ADR-004-deployment.md) (Hostinger Premium)
- **Relacionados:** [ADR-005](ADR-005-postgresql.md), [INFRASTRUCTURE.md](../INFRASTRUCTURE.md),
  [DEPLOY_VPS_COOLIFY.md](../DEPLOY_VPS_COOLIFY.md), [TASK-087](../tasks/TASK-087.md)

## Contexto

O banco oficial é o PostgreSQL 17 (ADR-005). A hospedagem compartilhada Hostinger Premium, escolhida
no ADR-004, oferece apenas MySQL/MariaDB e não atende. O provedor precisa oferecer:

- PostgreSQL 17;
- PHP 8.5 com `pdo_pgsql`, `intl`, `mbstring`, `bcmath`, `gd` e `zip`;
- Cron a cada minuto (`schedule:run` e fila `database` com `--stop-when-empty`);
- TLS, backups e acesso para operar o deploy;
- dados preferencialmente no Brasil (LGPD e latência para os clientes das barbearias).

Em 2026-12-09 o responsável pelo produto acrescentou dois requisitos: rodar outros projetos na mesma
VPS (React/Laravel, Python e Rust) e usar Docker, que quer aprender. Isso muda a restrição do
AGENTS.md que proibia Docker em produção (ver "Mudança nas restrições do AGENTS.md" abaixo).

Todas as capacidades abaixo foram conferidas nas páginas oficiais em 2026-12-08. Preços em dólar,
sem impostos, sujeitos a mudança. Reconferir antes de contratar.

## Opções avaliadas

### A1. VPS Hostinger (data center no Brasil) + Coolify — escolhida

Mesma VPS da opção A2, com Ubuntu 24.04 limpo e o Coolify instalado pelo script oficial. O Coolify é uma
plataforma de código aberto, instalada no próprio servidor, que publica cada projeto em contêineres
Docker.

| Requisito | Situação | Fonte |
|---|---|---|
| Localização e plano | KVM 2 no data center do Brasil, como na opção A2 | [Hostinger VPS Brasil][hst-br] |
| Instalação | Script oficial no Ubuntu 24.04 limpo. A Hostinger anuncia um modelo com Coolify, mas ele não apareceu na compra | [Coolify: instalação][cool-install], [Hostinger Coolify][hst-coolify] |
| Custo do Coolify | "No Coolify license fee" na versão instalada no servidor | [Coolify: self-hosted x cloud][cool-cost] |
| Requisitos do Coolify | 2 núcleos, 2 GB RAM, 10 GB de disco; Ubuntu LTS 24.04 suportado; instalador exige root | [Coolify: instalação][cool-install] |
| Vários projetos | Cada aplicação tem build próprio: Nixpacks, Railpack, Dockerfile ou Docker Compose | [Coolify: builds][cool-builds] |
| PHP 8.5 | Pelo Dockerfile do projeto, com a imagem oficial `php:8.5-fpm`. O Nixpacks lista só até 8.4 | [Docker Hub: php][hub-php], [Nixpacks PHP][nix-php] |
| PostgreSQL 17 | Banco gerenciado pelo Coolify com imagem PostgreSQL 17 (padrão é 18) | [Coolify: PostgreSQL][cool-pg] |
| Cron | Scheduled Tasks dentro do contêiner, a cada minuto no mínimo | [Coolify: tarefas agendadas][cool-cron], [sintaxe cron][cool-cronsyn] |
| TLS | Proxy Traefik ou Caddy emite e renova o certificado | [Coolify: domínios][cool-dom] |
| SSH | Sim, acesso root completo | [Hostinger VPS Brasil][hst-br] |
| Backups | `pg_dump` agendado pelo Coolify com retenção e cópia em S3 compatível, além do backup semanal da Hostinger | [Coolify: backups][cool-bkp] |
| Deploy | GitHub App com deploy a cada push | [Coolify: auto deploy][cool-git] |

Custo estimado: cerca de **US$ 9/mês** (KVM 2 na promoção de 24 meses) e **US$ 15/mês** após a
renovação, mais o armazenamento externo dos backups.

### A2. VPS Hostinger (data center no Brasil) + Laravel Forge — recomendação anterior

| Requisito | Situação | Fonte |
|---|---|---|
| Localização | Data center da Hostinger no Brasil (a página não cita a cidade) | [Hostinger VPS Brasil][hst-br] |
| Plano | KVM 2: 2 vCPU, 8 GB RAM, 100 GB NVMe, 8 TB de tráfego. KVM 1: 1 vCPU, 4 GB, 50 GB | [Preços VPS Hostinger][hst-price] |
| Custo do servidor | KVM 2 a US$ 8,79/mês no plano de 24 meses (promoção), renovando a US$ 14,99/mês | [Preços VPS Hostinger][hst-price] |
| Gerenciador | Forge Hobby: US$ 12/mês, um servidor externo | [Preços Forge][forge-price] |
| Servidor próprio no Forge | Aceito, com Ubuntu 24.04 ou 26.04 x64 limpo e SSH de root habilitado | [Forge: provedores][forge-prov] |
| PostgreSQL 17 | O Forge instala PostgreSQL 13 a 18 no servidor | [Forge: bancos][forge-db] |
| PHP 8.5 | Disponível e padrão nos servidores novos do Forge | [Forge: PHP][forge-php], [changelog][forge-log] |
| Cron | Scheduler do Forge com frequências prontas ou expressão cron | [Forge: scheduler][forge-cron] |
| TLS | Let's Encrypt com renovação automática (exige assinatura ativa do Forge) | [Forge: domínios][forge-dom] |
| SSH | Sim, acesso root completo | [Hostinger VPS Brasil][hst-br] |
| Backups | Backup semanal gratuito da Hostinger. Dump diário do banco fica por nossa conta | [Hostinger VPS Brasil][hst-br], [BACKUP_RESTORE.md](../BACKUP_RESTORE.md) |

Custo estimado: cerca de **US$ 21/mês** (KVM 2 + Forge Hobby) e **US$ 27/mês** após a renovação da
VPS. Era a recomendação até 2026-12-09. Deixou de ser porque o Forge não gerencia contêineres, e o
responsável quer rodar projetos em Python e Rust com Docker na mesma VPS. O KVM 1 reduz o servidor para US$ 6,49/mês (renovação US$ 11,99), mas deixa pouca folga para
PHP e PostgreSQL na mesma máquina.

### B. Laravel Cloud com Serverless Postgres (PaaS) — não escolhida

| Requisito | Situação | Fonte |
|---|---|---|
| Localização | Nenhuma região na América do Sul. Postgres só em us-east-1, us-east-2, eu-central-1, eu-west-2, ap-southeast-1 e ap-southeast-2 | [Cloud: regiões (API)][cloud-reg], [Cloud: Postgres][cloud-pg] |
| PostgreSQL 17 | Suporta 17, 18 e 19 (19 é o padrão) | [Cloud: Postgres][cloud-pg] |
| PHP 8.5 | Suportado e padrão | [Cloud: runtimes][cloud-rt] |
| Cron | Toggle de Scheduler, roda `schedule:run` a cada minuto | [Cloud: tarefas agendadas][cloud-cron] |
| TLS | Automático em domínios próprios | [Cloud: domínios][cloud-dom] |
| SSH | Não encontrado na documentação lida. O servidor é gerenciado pela plataforma | [Cloud: documentação][cloud-docs] |
| Backups | Recuperação a qualquer ponto, retenção de 0 a 30 dias | [Cloud: Postgres][cloud-pg] |
| Custo | Starter US$ 5/mês + uso. Postgres cobrado por segundo acordado. Pelos exemplos da página, 1 CU custa cerca de US$ 0,106/h | [Cloud: preços][cloud-price] |

Custo estimado: **US$ 85/mês ou mais**. O Cron a cada minuto consulta a fila no banco, e o menor
intervalo para o Postgres hibernar é de 60 segundos, então o banco fica ativo o mês inteiro
(cerca de US$ 77 só de banco com 1 CU). A estimativa vem dos exemplos da página de preços, porque a
tabela de preços por hora não pôde ser lida.

### C. AWS na região de São Paulo (sa-east-1) — não escolhida

Os dados ficariam no Brasil, como na opção A1. Foram avaliadas três montagens, todas com Forge, que
poderia ser trocado pelo Coolify. Preços sob demanda em
dólar, sem impostos, para 730 horas por mês. Os preços de RDS e EC2 vêm da lista oficial de preços
da AWS para sa-east-1 (arquivos [RDS][aws-pl-rds] e [EC2][aws-pl-ec2], vigentes desde 2026-12-01).

| Requisito | C1. Lightsail + Forge | C2. Lightsail + banco gerenciado do Lightsail | C3. EC2 + RDS + Forge |
|---|---|---|---|
| Região São Paulo | Sim ([regiões do Lightsail][ls-reg]) | Sim para a instância. A página de regiões não diz se há banco gerenciado em São Paulo | Sim |
| PostgreSQL 17 | Sim, instalado pelo Forge | **Não**: a documentação lista PostgreSQL 12 a 16 ([bancos do Lightsail][ls-db]) | Sim, RDS tem PostgreSQL 17 ([versões do RDS][rds-ver]) |
| PHP 8.5, Cron, TLS | Pelo Forge, como na opção A2 | Pelo Forge, como na opção A2 | Pelo Forge, como na opção A2 |
| SSH | Sim | Sim na instância. Não no banco | Sim no EC2. Não no RDS |
| Backups | Snapshots pagos (US$ 0,05/GB-mês) + `pg_dump` | Snapshots do banco gerenciado | Backups automáticos do RDS |
| Servidor | 4 GB, 2 vCPU, 80 GB: US$ 24/mês ([preços do Lightsail][ls-price]). Em São Paulo a franquia de tráfego cai pela metade, e a página não mostra preço regional da instância | Instância de 2 GB (US$ 12) + banco Standard de 1 GB (US$ 15) | EC2 t4g.small, 2 GB: US$ 0,0268/h ≈ US$ 19,56/mês, mais disco EBS e IPv4 público |
| Banco | No próprio servidor | Incluído acima | RDS db.t4g.micro, 1 GB: US$ 0,034/h ≈ US$ 24,82/mês. Disco gp3 a US$ 0,219/GB-mês (20 GB ≈ US$ 4,38) |
| Custo estimado com Forge (US$ 12) | **≈ US$ 36/mês** | Descartada pelo PostgreSQL | **≈ US$ 61/mês ou mais** |

- **C1** era a alternativa mais direta à opção A2: mesma operação com Forge, infraestrutura da AWS e
  preço fixo. Custa cerca de US$ 15 a mais por mês, com metade da memória do KVM 2.
- **C2** não atende porque o banco gerenciado do Lightsail não oferece PostgreSQL 17 na documentação
  consultada.
- **C3** tira do projeto a manutenção do banco (backups automáticos, atualizações menores), mas custa
  cerca de três vezes a opção A2 e exige configurar VPC, grupos de segurança e IAM.
- Contas novas recebem até US$ 200 em créditos por 6 meses ([AWS Free Tier][aws-free]), o que não muda
  o custo recorrente.

Vale migrar para a AWS se o projeto passar a precisar de banco gerenciado ou de alta disponibilidade.
A arquitetura atual permite isso sem reescrever regras de negócio: basta trocar o `DB_HOST` para o RDS.

### D. VPS Hostinger sem gerenciador — variante descartada

Mesmo servidor da opção A1, configurado à mão (Nginx, PHP-FPM, PostgreSQL, Certbot, Cron). Não tem
custo de gerenciador, mas transfere para o projeto a instalação, as atualizações de segurança e a renovação do
TLS, sem histórico de deploy. Fica como saída caso o Coolify e o Forge deixem de atender.

## Decisão

Adotar a **opção A1**: VPS KVM 2 da Hostinger no data center do Brasil, com Ubuntu 24.04 e o Coolify
instalado pelo script oficial. O Barber Manager e os demais projetos rodam em contêineres gerenciados pelo Coolify.

- **Aplicação:** imagem Docker própria, definida por um `Dockerfile` no repositório, a partir da
  imagem oficial `php:8.5-fpm`, com Nginx, as extensões exigidas e os assets do Vite compilados no
  build. Nada de Node em execução no contêiner final.
- **Banco:** PostgreSQL 17 criado pelo Coolify, acessível só pela rede interna dos contêineres.
- **Cron:** Scheduled Task do Coolify com `php artisan schedule:run` a cada minuto, no contêiner da
  aplicação. A fila continua no driver `database`, processada pelo agendador com `--stop-when-empty`.
- **Arquivos:** `storage/` em volume persistente, para não perder uploads e logs a cada deploy.
- **TLS:** pelo proxy do Coolify. **Deploy:** GitHub App com deploy a cada push na `main`.
- **Desenvolvimento local:** continua sem Docker obrigatório (Herd + PostgreSQL local). O Docker é
  o formato de entrega em produção.

Se o Coolify deixar de atender, a opção A2 (Forge) usa o mesmo servidor e o mesmo PostgreSQL 17.

### Mudança nas restrições do AGENTS.md

O AGENTS.md proibia tornar Docker e acesso root obrigatórios. Com este ADR:

- **Docker** passa a ser o formato de entrega em produção. O código continua sem depender de
  Docker para rodar ou para os testes locais.
- **Root** é usado pelo instalador do Coolify e pela administração do servidor. A aplicação roda no
  contêiner sem precisar de privilégios no host.
- Seguem proibidos como requisito: Kubernetes, Redis, Horizon, Octane, workers permanentes,
  WebSockets próprios, microsserviços e Node em execução permanente.

Aceitar este ADR é aceitar essas mudanças.

## Segurança e LGPD

- **Região dos dados:** banco, arquivos e backups da VPS ficam no data center da Hostinger no Brasil.
  A cópia externa dos backups vai para armazenamento S3 compatível com região no Brasil (por exemplo,
  Amazon S3 em sa-east-1), a definir na TASK-080.
- **Backups:** backup semanal da VPS pela Hostinger, mais `pg_dump` diário agendado pelo Coolify,
  com cópia fora do servidor. O Coolify avisa que um backup concluído "only proves that Coolify
  created a file", então a restauração precisa ser testada antes do go-live, conforme
  [BACKUP_RESTORE.md](../BACKUP_RESTORE.md). Frequência e retenção finais entram na TASK-080.
- **Credenciais:** as variáveis de produção ficam só no Coolify, nunca na imagem nem no repositório.
  O acesso ao Coolify e à Hostinger usa 2FA. Login SSH só por chave. O painel do Coolify fica atrás
  de domínio com TLS, e a porta 8000 é fechada depois da configuração. A conta de administrador é
  criada logo após a instalação, e `/data/coolify/source/.env` é copiado para fora do servidor.
- **Isolamento entre projetos:** cada projeto tem seus contêineres, banco e variáveis. O banco do
  Barber Manager não é compartilhado com outros projetos nem exposto à internet.
- **Banco:** separar a role de migração da role de execução, como descrito em
  [INFRASTRUCTURE.md](../INFRASTRUCTURE.md). O PostgreSQL não fica exposto à internet.
- Rodar `php artisan security:check-production` no contêiner antes da abertura.

## Consequências

- **Positivas:** custo baixo; dados no Brasil; vários projetos de linguagens diferentes na mesma VPS;
  PostgreSQL 17 fixado pelo projeto; backups agendados com cópia externa pelo painel; ambiente de
  produção reproduzível pela imagem; sem mensalidade de gerenciador.
- **Negativas:** o projeto passa a manter o `Dockerfile`, a atualização do sistema, do Docker e do
  Coolify, e a restauração de backups. Os projetos dividem 2 vCPU e 8 GB de RAM, então um projeto
  pesado afeta os outros. Servidor único, sem alta disponibilidade. Os preços promocionais exigem
  pagar 24 meses adiantados. O PHP 8.5 depende do Dockerfile, já que o Nixpacks não o oferece.
- **Fora desta decisão:** contratação, provisionamento e deploy (TASK-080 e TASK-081). Contratar
  qualquer serviço exige autorização do responsável pelo produto.

[hst-br]: https://www.hostinger.com/vps/servers/brazil
[hst-price]: https://www.hostinger.com/pricing/vps-hosting
[forge-price]: https://laravel.com/forge/pricing
[forge-prov]: https://laravel.com/forge/docs/server-providers
[forge-db]: https://laravel.com/forge/docs/resources/databases
[forge-php]: https://laravel.com/forge/docs/servers/php
[forge-log]: https://laravel.com/forge/docs/changelog
[forge-cron]: https://laravel.com/forge/docs/resources/scheduler
[forge-dom]: https://laravel.com/forge/docs/sites/domains
[forge-sec]: https://laravel.com/forge/docs/servers/security
[cloud-reg]: https://laravel.com/cloud/docs/api/meta/list-regions
[cloud-pg]: https://laravel.com/cloud/docs/resources/databases/postgres
[cloud-rt]: https://laravel.com/cloud/docs/runtimes
[cloud-cron]: https://laravel.com/cloud/docs/scheduled-tasks
[cloud-dom]: https://laravel.com/cloud/docs/domains
[cloud-docs]: https://laravel.com/cloud/docs/intro
[cloud-price]: https://laravel.com/cloud/docs/pricing
[ls-price]: https://aws.amazon.com/lightsail/pricing/
[ls-reg]: https://docs.aws.amazon.com/lightsail/latest/userguide/understanding-regions-and-availability-zones-in-amazon-lightsail.html
[ls-db]: https://docs.aws.amazon.com/lightsail/latest/userguide/amazon-lightsail-choosing-a-database.html
[rds-ver]: https://docs.aws.amazon.com/AmazonRDS/latest/PostgreSQLReleaseNotes/postgresql-versions.html
[aws-pl-rds]: https://pricing.us-east-1.amazonaws.com/offers/v1.0/aws/AmazonRDS/current/sa-east-1/index.csv
[aws-pl-ec2]: https://pricing.us-east-1.amazonaws.com/offers/v1.0/aws/AmazonEC2/current/sa-east-1/index.csv
[aws-free]: https://aws.amazon.com/free/
[hst-coolify]: https://www.hostinger.com/vps/coolify-hosting
[cool-cost]: https://coolify.io/docs/core/selfhosted-cloud-comparison
[cool-install]: https://coolify.io/docs/start-with-self-hosted
[cool-builds]: https://coolify.io/docs/applications/builds/overview
[cool-pg]: https://coolify.io/docs/databases/postgresql
[cool-cron]: https://coolify.io/docs/applications/operations/scheduled-tasks
[cool-cronsyn]: https://coolify.io/docs/core/automation/cron-syntax
[cool-dom]: https://coolify.io/docs/core/networking/domains
[cool-bkp]: https://coolify.io/docs/databases/backups
[cool-git]: https://coolify.io/docs/applications/sources/github/auto-deploy
[hub-php]: https://hub.docker.com/_/php
[nix-php]: https://nixpacks.com/docs/providers/php
