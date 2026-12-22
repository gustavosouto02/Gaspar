# Design system do GASPAR

Referência da identidade visual do painel: logo, cores, componentes e regras de contraste.
Vale para o painel Filament (`/admin`), para a tela de login e para as telas do instalador.

O desenho de referência (diagnóstico das telas antigas, paleta, componentes e telas nos dois
temas) está no canvas *GASPAR — Logo e ícone*, página "Interface".

## Princípios

1. **Um laranja só.** A cor da marca é `#E9A23B` (`primary-400`) nos dois temas. Os outros
   tons saem da mesma escala; não introduza outro laranja ou âmbar.
2. **Texto escuro no laranja.** Botão primário com texto `#18181B` (8,2:1). Branco sobre o
   laranja dá 2,2:1 e não passa no mínimo de 4,5:1.
3. **Cheio é ação, suave é seleção.** Laranja cheio aparece na ação principal da tela (de
   preferência uma só). Item ativo do menu, aba ativa e Lista/Quadro usam fundo laranja
   suave com texto laranja escuro. Etiquetas e filtros ficam neutros.
4. **Tema escuro é zinco.** Fundos e superfícies seguem a escala zinco do Filament. O marinho
   aparece só na barra superior do tema claro.
5. **Contraste mínimo.** Texto 4,5:1; ícones, bordas de campo e componentes 3:1.

## Logo

O símbolo é a letra G desenhada num traço contínuo (o caminho de um processo), em zinco
`#18181B`, sobre um quadrado laranja `#E9A23B` de cantos arredondados. O nome usa
Space Grotesk 700 com espaçamento de 0,06em, convertido em curvas (não depende da fonte).

| Arquivo | Uso |
|---|---|
| `public/images/gaspar-logo.svg` | Símbolo + nome em **texto branco**. Barras superiores (marinho no tema claro, zinco no escuro). |
| `public/images/gaspar-logo-texto-escuro.svg` | Símbolo + nome em **texto escuro**. Fundos claros, como o login no tema claro. |
| `public/favicon.svg` | Favicon vetorial. Versão simplificada, com traço mais grosso, para 16 e 24 px. |
| `public/favicon.ico` | Favicon 16/32/48 px para navegadores antigos. |
| `public/apple-touch-icon.png` | Ícone de 180 px para "adicionar à tela de início". |

Regras de uso:

- Altura do logo na barra: `2rem` (32 px), definida em `brandLogoHeight` no `AdminPanelProvider`.
- Abaixo de 24 px, use só o símbolo (favicon), nunca o logo com nome.
- Não recolorir o G em branco: branco sobre o laranja não tem contraste suficiente em
  tamanhos pequenos.
- Quem escolhe entre texto branco e escuro é o CSS (seção "Logo" de `public/css/gaspar.css`);
  a view `resources/views/filament/brand/logo.blade.php` renderiza as duas versões.

## Cores

Os valores também estão em `tokens.json`, nesta mesma pasta.

### Escala da marca (`primary`)

| Tom | Hex | Uso principal |
|---|---|---|
| 50 | `#FEF8EC` | Fundo de etiqueta laranja (tema claro) |
| 100 | `#FCEDCF` | **Seleção** no tema claro (item ativo, aba, Lista/Quadro) |
| 200 | `#F8D99D` | Hover da seleção no tema claro |
| 300 | `#F2C16A` | **Texto em destaque** e hover do botão primário no tema escuro |
| 400 | `#E9A23B` | **Cor da marca**: botão primário, interruptor ligado, logo |
| 500 | `#D4861F` | Hover do botão primário no tema claro |
| 600 | `#A3600F` | Links e textos laranja do Filament no tema claro (5,0:1 sobre branco); anel de foco |
| 700 | `#8E5211` | Texto da seleção no tema claro (5,4:1 sobre o 100) |
| 800 | `#724213` | — |
| 900 | `#5E3713` | — |
| 950 | `#351C06` | — |

Neutros: `Color::Zinc` do Filament.

### Papéis por tema

| Papel | Tema escuro | Tema claro |
|---|---|---|
| Fundo da página | `#09090B` | `#FAFAFA` |
| Superfície (cards, menu lateral) | `#18181B` | `#FFFFFF` |
| Barra superior | `#18181B` | `#14213D` (marinho) |
| Campo | `#1F1F22` | `#FFFFFF` |
| Hover / linha | `#242427` | `#E4E4E7` |
| Borda | `#27272A` | `#E4E4E7` |
| Borda de campo | `#3F3F46` | `#C4C4CA` |
| Texto principal | `#FAFAFA` | `#18181B` |
| Texto secundário | `#A1A1AA` | `#52525B` |
| Placeholder / ícone auxiliar | `#8E8E96` | `#71717A` |
| Destaque (texto laranja) | `#F2C16A` | `#8E5211` (seleção) / `#A3600F` (links) |
| Seleção (fundo suave) | `#2A2214` | `#FCEDCF` |
| Botão primário | `#E9A23B` | `#E9A23B` |
| Texto no botão primário | `#18181B` | `#18181B` |

### Barra superior no tema claro

| Elemento | Cor |
|---|---|
| Fundo | `#14213D` |
| Nome, ícones em hover | `#FFFFFF` |
| Ícones | `#D3DAE6` |
| Campo de busca | fundo `#1A2847`, borda `#33476F` |
| Placeholder e ícone da busca | `#93A0B8` (5,5:1) |
| Avatar | fundo `#3F3F46`, iniciais brancas |

### Cores de estado

Padrões do Filament (`danger`, `success`, `warning`, `info`). Como texto, todas passam de
4,5:1 nos dois temas. Não use `warning` para ações: o amarelo se confunde com o laranja da
marca.

## Componentes

| Componente | Regra |
|---|---|
| **Botão primário** | Fundo `#E9A23B`, texto e ícone `#18181B`. Uma ação principal por tela. |
| **Botão secundário** | `color('gray')`: fundo da superfície, contorno, texto principal. Ex.: "Criar nova versão". |
| **Ação em tabela** | "Editar" como link laranja (`primary`), "Excluir" como link `danger`. |
| **Item ativo do menu** | Fundo de seleção + texto e ícone em destaque, peso 600. Nunca laranja cheio. |
| **Ícones do menu** | Inativos em `#71717A` no claro (4,6:1). |
| **Abas** | A ativa usa o mesmo estilo do item ativo do menu. |
| **Lista/Quadro** | Botões com a classe `gaspar-view-toggle` e `aria-pressed`. O selecionado usa a seleção suave. |
| **Etiquetas de tipo** | `color('gray')` e rótulo em português (`FieldTypeEnum::badgeLabel()`). |
| **Campos** | Borda `#C4C4CA` no claro; placeholder `#8E8E96` no escuro. |
| **Dados somente leitura** | Nas telas de visualizar, o valor aparece em texto principal, não em cinza. |
| **Interruptor** | Ligado em `#E9A23B` nos dois temas. |
| **Foco** | Anel de 2px: `#A3600F` no claro, `#E9A23B`/`primary-500` no escuro. |
| **Cards do Kanban** | Estilo "post-it" (`.gaspar-postit`), sempre com texto escuro. |

## Tipografia

- **Interface:** Inter, a fonte padrão do Filament.
- **Logo:** Space Grotesk 700, só no logo e já convertida em curvas nos SVGs.

## Onde está implementado

O app não tem build de Tailwind: o Filament usa o CSS compilado dele, e o visual próprio
fica em CSS puro.

| Arquivo | O que faz |
|---|---|
| `app/Providers/Filament/AdminPanelProvider.php` | Escala `primary`, `gray` zinco, logo, favicon, avatar e o hook que carrega o CSS. |
| `public/css/gaspar.css` | Regras visuais (seção "Identidade visual" e cards post-it). |
| `resources/views/filament/hooks/gaspar-theme.blade.php` | Carrega o CSS e os ícones no `<head>`. |
| `resources/views/filament/hooks/header-actions.blade.php` | Botão "Nova demanda" e busca da barra superior. |
| `resources/views/filament/brand/logo.blade.php` | As duas versões do logo. |
| `app/Filament/AvatarProviders/GasparAvatarProvider.php` | Avatar com iniciais em SVG local. |

### Ao mudar uma cor

1. Atualize `tokens.json` e as tabelas deste documento.
2. Se for a escala `primary`, mude também o array em `AdminPanelProvider`.
3. Se for uma cor de papel, mude a variável no `:root` de `public/css/gaspar.css`.
4. Confira o contraste do par texto/fundo (texto 4,5:1, componentes 3:1) e anote no
   comentário da seção "Identidade visual".
5. Ao atualizar o Filament, confira se as classes usadas no CSS ainda existem.
   - **Classes:** `fi-btn`, `fi-color-primary`, `fi-sidebar-item`, `fi-tabs-item`, `fi-input-wrp`, `fi-topbar` e `fi-sidebar-header`.
   - **Teste visual:** login, Minhas Demandas e Processos › Visualizar, nos dois temas.
