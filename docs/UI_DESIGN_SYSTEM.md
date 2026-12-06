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

## 4. Acessibilidade e responsividade

- Garantir contraste adequado (AA) ao combinar texto e superfícies.
- Layout funcional em desktop, notebook, tablet e smartphone.
- Portal público de agendamento: abordagem **mobile-first**.
- Preparar para PWA futura (não obrigatória na 1ª versão).

## 5. Personalização por barbearia (planejado)

Permitir personalização de cores/identidade por tenant (colunas de cor primária/secundária no
cadastro da empresa). Implementação ocorrerá nas fases de painel e configurações.
