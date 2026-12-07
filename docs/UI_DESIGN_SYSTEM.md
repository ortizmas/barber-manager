# UI DESIGN SYSTEM — Barber Manager

> Status: **tokens (FASE 01) e tema dos painéis (FASE 03, TASK-024)** implementados.
> Componentes continuam a evoluir ao longo das fases seguintes.

## 1. Direção visual

Interface SaaS moderna, elegante e profissional — **não** um painel administrativo genérico.
Base em preto/grafite, branco/cinza neutro e **verde Flexcod** como cor de destaque. Priorizar legibilidade,
espaçamento, alinhamento, hierarquia visual e consistência; evitar excesso de sombras, bordas, cores
e animações.

## 2. Paleta

| Token | Hex | Uso |
|---|---|---|
| `brand-500` (Primary) | `#008000` | Destaques, ações principais |
| `ink` (Dark) | `#060707` | Textos fortes, sidebar |
| `canvas` (Background) | `#F5F5F5` | Fundo de página |
| `surface` (Surface) | `#FFFFFF` | Cards e superfícies |
| `content` (Text) | `#19231C` | Texto padrão |
| `muted` (Muted) | `#586359` | Texto secundário |
| `success` | `#16A34A` | Sucesso |
| `warning` | `#D97706` | Alerta |
| `danger` | `#DC2626` | Erro/perigo |

Escala completa do verde (`brand-50` … `brand-900`) definida em
[resources/css/tokens.css](../resources/css/tokens.css) (fonte única, importada por `app.css` e pelo tema
dos painéis).

## 3. Implementação

- Tokens declarados via `@theme` do **Tailwind CSS 4** em
  [resources/css/tokens.css](../resources/css/tokens.css), expostos como utilitários
  (`bg-brand-500`, `text-muted`, `bg-canvas`, …). O site público/convites importa esses
  tokens por [app.css](../resources/css/app.css).
- Filament: cor `primary` do painel configurada em [config/brand.php](../config/brand.php) e **tema compartilhado** registrado via
  `viteTheme` em [AdminPanelProvider](../app/Providers/Filament/AdminPanelProvider.php) e
  [AppPanelProvider](../app/Providers/Filament/AppPanelProvider.php).
- Tema dos painéis: [resources/css/filament/theme.css](../resources/css/filament/theme.css) importa o
  tema base do Filament 5 + os tokens do projeto e aplica o layout profissional — **sidebar lateral
  esquerda escura** (`ink` `#060707`) com destaques verdes, superfície de conteúdo em `canvas`,
  largura total e sidebar recolhível no desktop.
- A navegação lateral usa abas recolhíveis do Filament. No Master, os grupos são **Plataforma**,
  **Usuários** e **Comercialização**. No painel da barbearia, são **Agendamentos**, **Cadastros**,
  **Financeiro**, **Estoque**, **Fidelidade**, **Relatórios** e **Empresa**. As abas e os atalhos respeitam as
  permissões do perfil. Na sidebar expandida, títulos discretos e links recuados distinguem os grupos.
  O item atual tem fundo verde suave, texto verde e um marcador lateral. A navegação mantém rótulos
  que podem quebrar linha, foco visível e uma largura que deixa espaço para fechar o menu no celular.
- Fonte: *Instrument Sans* (carregada via `laravel-vite-plugin/fonts`).

A paleta parte do verde, do quase preto e do cinza claro usados no site da marca. [Flexcod](https://flexcod.com/)

### Padrões dos painéis

Os painéis usam [components.css](../resources/css/filament/components.css) para superfícies,
bordas, raios, espaçamento, foco e contraste nos modos claro e escuro. [theme.css](../resources/css/filament/theme.css)
compõe os tokens Flexcod, os componentes e o estilo da sidebar. Use os controles e estados do Filament
ao criar telas novas. A referência visual foi a hierarquia de navegação, busca e indicadores da
[TailAdmin](https://demo.tailadmin.com/).

| Componente | Padrão |
|---|---|
| Sidebar e cabeçalho | Sidebar de 17,5 rem no desktop. Manter contexto de empresa e item ativo visíveis. Busca global no topo e busca de registros dentro da lista. |
| Dashboard | Alinhar valores e títulos de KPIs. Usar a ação mais frequente como CTA do cabeçalho, condicionada à permissão. |
| Formulários e detalhes | Agrupar campos por finalidade. Usar a mesma superfície de seções e uma largura confortável de leitura em cadastros e edições. |
| Tabelas e filtros | Destacar o nome do registro, identificar a busca e manter a rolagem horizontal na lista quando necessário. Quando a busca não retornar dados, orientar como voltar aos resultados. |
| Ações, modais e alertas | Usar ações nativas para manter validação, estados de carregamento e confirmação. Diferenciar a ação principal e preservar o foco pelo teclado. |
| Paginação | Usar os controles nativos e destacar a página selecionada. |

O diagnóstico comparou Dashboard, Agenda, listas, formulários e configurações. A busca global e a
busca local se confundiam, os valores dos KPIs variavam de posição com a quebra dos rótulos e o
cadastro de clientes misturava identificação com autorizações. A revisão visual usou telas do
Filament renderizadas com dados de teste, em desktop, tablet de 768 px e celular de 360 px.
A suíte PostgreSQL passou com 366 testes e 2695 asserções. O build e o Pint passaram.

### Seletores e filtros pesquisáveis

Mostre as opções iniciais ao abrir o seletor. A busca serve para reduzir a lista ou localizar
opções além da primeira página. Os relacionamentos usam o limite do Filament de 50 opções por
página. Seletores com busca própria mantêm seus limites e reutilizam os mesmos filtros de empresa,
estado e dependências para a lista inicial. No portal, mostre até 10 serviços válidos do profissional
selecionado e ofereça busca e expansão quando houver mais opções.

### Mensagens de indisponibilidade

Em módulos do painel bloqueados pelo plano, explique a restrição e ofereça o retorno à visão
geral. No portal público, use a mesma mensagem de indisponibilidade para links inválidos e
portais desativados. Preserve os códigos HTTP e a resposta JSON existente.

## 4. Acessibilidade e responsividade

- Garantir contraste adequado (AA) ao combinar texto e superfícies.
- Layout funcional em desktop, notebook, tablet e smartphone.
- Portal público de agendamento: abordagem **mobile-first**.
- Preparar para PWA futura (não obrigatória na 1ª versão).

## 5. Personalização por barbearia (planejado)

Permitir personalização de cores/identidade por tenant (colunas de cor primária/secundária no
cadastro da empresa). Implementação ocorrerá nas fases de painel e configurações.
