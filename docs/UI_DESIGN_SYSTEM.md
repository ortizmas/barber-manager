# UI DESIGN SYSTEM — Barber Manager

> Status: **tokens (FASE 01) e tema dos painéis (FASE 03, TASK-024)** implementados.
> Componentes continuam a evoluir ao longo das fases seguintes.

## 1. Direção visual

Interface SaaS moderna, elegante e profissional — **não** um painel administrativo genérico.
Base em preto/grafite, branco/cinza neutro e **dourado** como cor de destaque. Priorizar legibilidade,
espaçamento, alinhamento, hierarquia visual e consistência; evitar excesso de sombras, bordas, cores
e animações.

## 2. Paleta

| Token | Hex | Uso |
|---|---|---|
| `brand-500` (Primary) | `#C6A15B` | Destaques, ações principais |
| `ink` (Dark) | `#111827` | Textos fortes, sidebar |
| `canvas` (Background) | `#F8FAFC` | Fundo de página |
| `surface` (Surface) | `#FFFFFF` | Cards e superfícies |
| `content` (Text) | `#1F2937` | Texto padrão |
| `muted` (Muted) | `#6B7280` | Texto secundário |
| `success` | `#16A34A` | Sucesso |
| `warning` | `#D97706` | Alerta |
| `danger` | `#DC2626` | Erro/perigo |

Escala completa do dourado (`brand-50` … `brand-900`) definida em
[resources/css/tokens.css](../resources/css/tokens.css) (fonte única, importada por `app.css` e pelo tema
dos painéis).

## 3. Implementação

- Tokens declarados via `@theme` do **Tailwind CSS 4** em
  [resources/css/tokens.css](../resources/css/tokens.css), expostos como utilitários
  (`bg-brand-500`, `text-muted`, `bg-canvas`, …). O site público/convites importa esses
  tokens por [app.css](../resources/css/app.css).
- Filament: cor `primary` do painel configurada para `#c6a15b` e **tema compartilhado** registrado via
  `viteTheme` em [AdminPanelProvider](../app/Providers/Filament/AdminPanelProvider.php) e
  [AppPanelProvider](../app/Providers/Filament/AppPanelProvider.php).
- Tema dos painéis: [resources/css/filament/theme.css](../resources/css/filament/theme.css) importa o
  tema base do Filament 5 + os tokens do projeto e aplica o layout profissional — **sidebar lateral
  esquerda escura** (`ink` `#111827`) com destaques dourados, superfície de conteúdo em `canvas`,
  largura total e sidebar recolhível no desktop.
- A navegação lateral usa abas recolhíveis do Filament. No Master, os grupos são **Plataforma**,
  **Usuários** e **Comercialização**. No painel da barbearia, são **Agendamentos**, **Cadastros**,
  **Financeiro**, **Estoque**, **Fidelidade** e **Empresa**. As abas e os atalhos respeitam as
  permissões do perfil. A seção da página atual recebe destaque, inclusive no modo compacto.
- Fonte: *Instrument Sans* (carregada via `laravel-vite-plugin/fonts`).

## 4. Acessibilidade e responsividade

- Garantir contraste adequado (AA) ao combinar texto e superfícies.
- Layout funcional em desktop, notebook, tablet e smartphone.
- Portal público de agendamento: abordagem **mobile-first**.
- Preparar para PWA futura (não obrigatória na 1ª versão).

## 5. Personalização por barbearia (planejado)

Permitir personalização de cores/identidade por tenant (colunas de cor primária/secundária no
cadastro da empresa). Implementação ocorrerá nas fases de painel e configurações.
