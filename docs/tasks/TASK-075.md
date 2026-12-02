# TASK-075 — Revisão de LGPD

## Status

COMPLETED

## Objetivo

Inventariar os fluxos de dados pessoais, reduzir armazenamento desnecessário no portal e tornar visível o canal da barbearia para solicitações de titulares.

## Dependências

TASK-025 (configurações), TASK-039 (portal), TASK-069 e TASK-070 (autorizações de contato), TASK-073 (exportações) e TASK-074 (segurança).

## Escopo

Revisão técnica de finalidade, minimização, transparência, retenção, compartilhamento e direitos dos titulares. Correções no portal e configuração de contato público.

## Fora do escopo

Implantação de política definitiva, definição jurídica de bases legais e prazos, atendimento de solicitações reais e eliminação automática de registros.

## Regras de negócio

- O portal identifica a barbearia, explica os dados usados na reserva e mostra o e-mail público de privacidade quando configurado. O e-mail administrativo não é publicado automaticamente.
- A coleta do telefone para a reserva segue separada das autorizações de lembretes e de contato via WhatsApp.
- Erros de reserva no navegador deixam de persistir nome e telefone como dados para repopular o formulário.

## Segurança e autorização

A publicação do endereço depende da permissão de configurações da própria empresa. A existência de um contato público não autoriza a divulgação de dados a quem escrever ao endereço. Verifique a identidade e a relação com o agendamento por canal apropriado antes de revelar dados.

## Inventário técnico

| Fluxo | Dados e finalidade observados | Compartilhamento e retenção a definir |
|---|---|---|
| Portal e agenda | Nome e telefone para registro da reserva e contato operacional. Histórico de serviço, unidade, horário e situação vinculado ao cliente. | Definir retenção por finalidade, inclusive reservas canceladas e cadastros criados pelo portal. |
| Contas e profissionais | Nome, e-mail, telefone quando cadastrado, vínculos, funções, credenciais protegidas e eventos de operação para acesso e gestão. | Definir ciclo de desligamento, histórico necessário e tratamento de dados em sessões e backups. |
| Notificações e WhatsApp | Preferências de contato e datas de autorização. E-mail de lembrete usa o endereço do cliente e dados mínimos da reserva. WhatsApp manual usa telefone e link temporário. | Mapear SMTP, Meta e hospedagem, acessos, localização, prazos e, quando aplicável, transferência internacional. A data registrada sozinha não documenta como o aceite foi obtido. |
| Financeiro, SaaS e exportações | Registros de pagamentos, transações, usuários operadores e solicitações de exportação. CSV gerencial pode conter nomes de profissionais. | Separar obrigação de retenção financeira do cadastro operacional. Definir prazo e acesso da auditoria e tratamento dos arquivos baixados. Confirmar contrato e fluxo com a Stripe. |
| Infraestrutura | Sessões, filas, backups e logs podem conter identificadores, contatos ou tokens. | Definir expiração e descarte, revisar configuração do mailer e mascarar tokens e dados pessoais nos logs de acesso. |

## Tratamento de solicitações e decisões para publicação

1. Confirmar os papéis por operação. A hipótese de trabalho é que a barbearia decide sobre agenda e cadastro e a plataforma executa essas operações sob suas instruções. A plataforma pode ter finalidades próprias para contas, cobrança e segurança.
2. Aprovar o aviso público definitivo, as bases legais de cada finalidade, o canal monitorado e os responsáveis pelo atendimento. O aviso do portal desta tarefa descreve o funcionamento técnico atual.
3. Registrar a solicitação, verificar identidade com o mínimo de dados, encaminhar ao controlador responsável e responder por meio seguro. Os recursos existentes permitem corrigir o cadastro e revogar preferências. A exportação de relatórios não implementa resposta de acesso ou portabilidade do titular.
4. Aprovar uma matriz de retenção por finalidade e procedimento de anonimização ou eliminação, com tratamento para vínculos históricos, backups e exceções de retenção aplicáveis. A revisão não altera nem remove cadastros existentes.
5. Definir registro de evidência de consentimento e revogação, fluxos com fornecedores e responsáveis por avaliação e comunicação de incidentes. Verificar as condições reais antes da publicação.

Referências oficiais para validação dessas decisões. [LGPD, especialmente arts. 6º, 7º, 9º, 15, 16, 18 e 46](https://planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709compilado.htm) · [Direitos dos titulares — ANPD](https://www.gov.br/anpd/pt-br/assuntos/titular-de-dados/direito-dos-titulares) · [Guia de agentes de tratamento — ANPD](https://www.gov.br/anpd/pt-br/centrais-de-conteudo/materiais-educativos-e-publicacoes/Segunda_Versao_do_Guia_de_Agentes_de_Tratamento_retificada.pdf/@@display-file/file).

## Arquivos relevantes

- `app/Filament/Pages/CompanySettings.php`
- `app/Http/Requests/PublicBookingRequest.php`
- `app/Http/Controllers/PublicBookingController.php`
- `resources/views/booking/show.blade.php`

## Critérios de aceitação

Aviso visível, e-mail público isolado por empresa, erros sem cópia de contatos na sessão e pendências documentadas com os fluxos afetados.

## Testes obrigatórios

Testar publicação do contato, isolamento entre empresas, validação sem persistência de contatos na sessão e regressão dos cadastros e das autorizações no PostgreSQL.

## Decisões técnicas

Usar um campo explícito de publicação, independente do e-mail cadastral da empresa. O portal preserva suas mensagens de erro e pede que nome e telefone sejam digitados novamente.

## Resultado

Migration aplicada no PostgreSQL local. Os testes focados passaram com 32 testes e 271 asserções. Pint, build e `git diff --check` passaram. A suíte completa passou com 342 testes e 2436 asserções no PostgreSQL.
