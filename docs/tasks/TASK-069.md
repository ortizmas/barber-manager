# TASK-069 — Integração com WhatsApp

## Status

COMPLETED

## Objetivo

Compartilhar com o cliente a confirmação de um agendamento usando o recurso oficial de conversa em um clique do WhatsApp.

## Dependências

TASK-026 (clientes), TASK-036 (Agenda) e TASK-040 (confirmação por link).

## Escopo

Registrar a autorização no cadastro do cliente. Oferecer **Abrir no WhatsApp** em **Agenda → Gerar link** para clientes autorizados. A conversa abre com a mensagem preenchida, pronta para revisão e envio pelo operador.

## Fora do escopo

API do WhatsApp Business, envio automático, recebimento de mensagens, lembretes e registro de entrega.

## Regras de negócio

- A autorização começa desativada e pode ser revogada no cadastro.
- Alterar o número para outro destino invalida a autorização anterior. Para registrar nova autorização, salve o número e então registre a autorização para ele.
- O número precisa ter DDD no Brasil ou DDI explícito com sinal de mais para destinos internacionais. Números brasileiros já registrados com o DDI 55 também são aceitos.
- A mensagem inclui nome da barbearia, horário local e o link temporário de confirmação. A conversa permanece sob controle do operador.

## Segurança e autorização

O cadastro usa as permissões existentes de clientes, e o compartilhamento exige permissão de alteração do agendamento. O backend consulta agendamento e cliente no tenant atual, verifica a autorização do cliente ativo e valida o token antes de montar a URL. O portal continua exigindo POST com CSRF para efetivar a confirmação.

## Arquivos relevantes

- `app/Actions/Appointments/ShareConfirmationOnWhatsApp.php`
- `app/Actions/Customers/SaveCustomer.php`
- `app/Support/WhatsApp/ClickToChat.php`
- `database/migrations/2026_12_01_200043_add_whatsapp_consent_to_customers.php`

## Critérios de aceitação

Um operador autorizado abre a conversa com o número e a mensagem corretos. Clientes sem autorização, agendamentos externos e tokens inválidos não geram links para WhatsApp.

## Testes obrigatórios

Validar no PostgreSQL o cadastro, a troca de número, a ausência de autorização, o isolamento entre duas empresas e a URL gerada no modal.

## Decisões técnicas

Usar o recurso [Conversa em um clique](https://faq.whatsapp.com/5913398998672934/?locale=pt_BR), que dispensa credenciais e chamadas de API. O aplicativo abre a conversa em nova aba somente ao clicar.

## Resultado

Migration aplicada no PostgreSQL local. Os 35 testes focados passaram com 377 asserções. Pint, build e `git diff --check` passaram. A suíte completa passou com 329 testes e 2266 asserções no PostgreSQL. A validação verificou a URL gerada no modal, sem enviar mensagens reais.
