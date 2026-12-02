# TASK-078 — Revisão de responsividade

## Status

COMPLETED

## Objetivo

Revisar a exibição das telas principais em larguras de celular, tablet e desktop e corrigir os problemas observados.

## Dependências

Painéis Filament, portal de reserva, Agenda, dashboard operacional e relatórios.

## Escopo

Portal público, confirmação, Agenda, dashboard operacional, relatórios financeiro e gerencial e listagem de empresas do Master.

## Fora do escopo

Mudanças de identidade visual, revisão em aparelhos físicos e publicação.

## Regras de negócio

- Os modos e a ordem da Agenda são mantidos ao mudar a largura.
- As tabelas de relatório preservam todas as colunas e permitem rolagem dentro da própria região.
- Nomes e contatos longos podem quebrar linha. O nome da barbearia usa o contraste da sidebar.

## Segurança e autorização

A revisão usa HTML gerado pela suíte em PostgreSQL com dados fictícios. As mudanças estão nas views e preservam as policies e rotas existentes.

## Arquivos relevantes

- `resources/views/filament/company/pages/appointment-calendar.blade.php`
- `resources/views/filament/company/pages/financial-reports.blade.php`
- `resources/views/filament/company/pages/management-reports.blade.php`
- `resources/views/booking/show.blade.php`

## Critérios de aceitação

A Agenda adapta o número de colunas ao espaço após a sidebar. Os relatórios cabem no painel com rolagem da tabela acessível por teclado. A confirmação e o portal continuam legíveis em largura estreita.

## Testes obrigatórios

Conferir as telas no Chrome headless, verificar colunas, regiões com rolagem e dimensões dos controles. Executar build e regressão completa no PostgreSQL.

## Decisões técnicas

A Agenda usa consultas de contêiner do Tailwind para decidir as colunas pelo espaço real. Os controles de navegação do período e da visualização têm altura mínima de 44 px. A região de rolagem dos relatórios tem nome acessível, foco por teclado e indicador visual.

## Resultado

- Chrome headless passou em 42 combinações de sete telas e seis larguras (320, 390, 768, 1280, 1440 e 1920 px) com CSS compilado. Todas mantiveram a rolagem horizontal dentro das tabelas quando necessária.
- Com a sidebar aberta em 1280 px, a Agenda passou de sete colunas de cerca de 118 px para três de cerca de 291 px. Em 1920 px, manteve sete colunas. Os cinco controles medidos tiveram 44 px de altura.
- A medição usou HTML renderizado pela suíte, com scripts locais do painel. As interações Livewire foram validadas pelos testes HTTP e Livewire do PostgreSQL.
- O build, Pint e `git diff --check` passaram. Os 46 testes focados passaram com 479 asserções.
- A regressão inicial identificou instabilidade no limite de tempo de um teste Stripe. O relógio desse teste foi fixado. Após a correção, a suíte completa passou com 342 testes e 2439 asserções no PostgreSQL.
