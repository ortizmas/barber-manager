# UI DESIGN SYSTEM — Barber Manager

> Status: **tokens definidos (FASE 01)**. Componentes serão construídos ao longo das fases seguintes.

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

Escala completa do dourado (`brand-50` … `brand-900`) definida em `resources/css/app.css`.

## 3. Implementação

- Tokens declarados via `@theme` do **Tailwind CSS 4** em
  [resources/css/app.css](../resources/css/app.css), expostos como utilitários
  (`bg-brand-500`, `text-muted`, `bg-canvas`, …).
- Filament: cor `primary` do painel configurada para `#c6a15b` em
  [AdminPanelProvider](../app/Providers/Filament/AdminPanelProvider.php).
- Fonte: *Instrument Sans* (carregada via `laravel-vite-plugin/fonts`).

## 4. Acessibilidade e responsividade

- Garantir contraste adequado (AA) ao combinar texto e superfícies.
- Layout funcional em desktop, notebook, tablet e smartphone.
- Portal público de agendamento: abordagem **mobile-first**.
- Preparar para PWA futura (não obrigatória na 1ª versão).

## 5. Personalização por barbearia (planejado)

Permitir personalização de cores/identidade por tenant (colunas de cor primária/secundária no
cadastro da empresa). Implementação ocorrerá nas fases de painel e configurações.
