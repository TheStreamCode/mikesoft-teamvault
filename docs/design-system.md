# TeamVault Paper Design System

TeamVault Paper is the visual language for every Mikesoft TeamVault admin screen. It is built for a WordPress plugin dashboard: dense, task-oriented, keyboard-friendly, and quiet enough to sit beside the WordPress admin frame. The canvas feels like warm paper; work surfaces are white sheets separated by hairlines; a single blue action anchors each screen; accent hues are punctuation rather than decoration.

This document is the reference for changes to `assets/css/admin.css` and the shared header partial in `admin/views/partials/page-header.php`. It describes intent and rules, not a component library to import.

## 1. Principles

1. **Paper, not glass.** The page canvas is warm off-white. Cards are white sheets with a 1px hairline. Content surfaces do not use drop shadows.
2. **One blue decision per screen.** One filled blue primary action per view. Secondary actions use white surfaces with hairline borders; tertiary actions are ghost buttons or text.
3. **Editorial hierarchy at dashboard scale.** Page titles use tight tracking and confident weight. The serif accent is reserved for the page introduction and the information panel heading; never for labels or controls.
4. **Color as punctuation.** Accent hues appear as a title mark, status pill, small accent card, or one tinted filter panel. They never paint a full page.
5. **State before decoration.** Hover, focus, selected, disabled, loading, empty, warning, and destructive states are designed before ornament.
6. **Accessible by construction.** WCAG AA text contrast, visible focus rings, 44px touch targets on coarse pointers, and no color-only meaning.

## 2. Adapting a marketing language to a dashboard

The design system intentionally borrows the warmth and confidence of editorial layouts while removing marketing-page conventions:

| Editorial pattern | TeamVault Paper adaptation |
| --- | --- |
| 72–96px display headlines | 34–40px page titles; 28–32px on small screens |
| Full-bleed accent sections | Compact accent cards, title marks, and one tinted filter panel |
| Illustration rows and character marks | Four small accent dots in the page header; no character illustrations |
| 80px section gaps | 20–28px dashboard rhythm |
| Large serif pull-quotes | 15–17px serif page introduction, one or two lines |
| Logo walls and product mockups | None; the File Manager itself is the product surface |

## 3. Tokens

Tokens live in the `:root` block of `assets/css/admin.css`. The `--pdm-*` namespace is retained for compatibility with existing overrides and integrations. New work should consume the semantic aliases rather than raw hex values.

### 3.1 Color

| Token | Value | Use |
| --- | --- | --- |
| `--pdm-paper` | `#f6f5f4` | Page canvas |
| `--pdm-paper-deep` | `#efece9` | Recessed tracks, spinners, empty surfaces |
| `--pdm-paper-soft` | `#fbfaf9` | Table headers, inset rows, quiet cards |
| `--pdm-surface` | `#ffffff` | Cards, inputs, popovers, modal sheets |
| `--pdm-ink` | `#000000` | Primary text |
| `--pdm-ink-soft` | `#111111` | Secondary dark text |
| `--pdm-graphite` | `#615d59` | Body and helper text with a warm cast |
| `--pdm-stone` | `#696969` | Lower-emphasis text on white |
| `--pdm-line` | `rgba(0, 0, 0, 0.08)` | Hairline borders |
| `--pdm-line-strong` | `rgba(0, 0, 0, 0.16)` | Hover borders, dashed empty states |
| `--pdm-blue` | `#0075de` | Filled primary action |
| `--pdm-blue-hover` | `#0068cc` | Primary hover |
| `--pdm-blue-text` | `#005fb8` | Blue text and links on light surfaces (AA) |
| `--pdm-sky-tint` | `#e6f3fe` | Selected rows, info tint, secondary action wash |
| `--pdm-sky-wash` | `#62aef0` | Sky accent, decorative dots |
| `--pdm-marigold` | `#ffb110` | Main title mark, storage card, warm accent |
| `--pdm-saffron` | `#e89d01` | Folder icons, warm secondary accent |
| `--pdm-coral` | `#f64932` | Warm accent card and title mark |
| `--pdm-vermillion` | `#e32d14` | Strong warm accent, PDF icon |
| `--pdm-signal-blue` | `#097fe8` | Blue accent dot |
| `--pdm-mocha` | `#b18164` | Earthy accent dot and archive icon |
| `--pdm-midnight` | `#02093a` | Dark information panel, preview backdrop |
| `--pdm-peach` | `#f6d5b8` | Soft title mark, icon medallions |

Functional tints:

| Pair | Background | Text | Use |
| --- | --- | --- | --- |
| Success | `--pdm-success-tint` `#e8f3e9` | `--pdm-success-text` `#2f7a4f` | Upload/create chips, success notices |
| Warning | `--pdm-warning-tint` `#fff1cc` | `--pdm-warning-text` `#9a6200` | Warnings, move/rename chips, storage alert |
| Danger | `--pdm-danger-tint` `#fde6e2` | `--pdm-danger-text` `#a82a16` | Delete chips, destructive panel, errors |
| Info | `--pdm-info-tint` `#e6f3fe` | `--pdm-info-text` `#005fae` | Download chips, informational surfaces |

Rules:

- Use `--pdm-blue-text` for blue text on paper or white. `--pdm-blue` alone falls below AA for normal text on the paper canvas.
- Never put white text on coral or sky. Use ink. White is reserved for midnight, the blue primary button, and the danger-filled button.
- Mocha is decorative; do not use it for text.
- No gradients. Depth comes from paper-to-white contrast, hairlines, and flat accent fills.

### 3.2 Typography

| Token | Stack |
| --- | --- |
| `--pdm-font-sans` | Inter when installed, then the system UI stack |
| `--pdm-font-serif` | Iowan Old Style, Palatino, Georgia fallback |
| `--pdm-font-mono` | System monospace stack |

No web fonts are loaded. The sans stack must remain a system stack so the plugin makes no external requests.

Scale in use:

| Role | Size | Weight | Tracking | Line height |
| --- | --- | --- | --- | --- |
| Page title | 40px | 600 | `-0.032em` | 1.06 |
| Page title, small | 34px / 30px / 28px | 600 | `-0.032em` / `-0.028em` | 1.08 |
| Serif introduction | 17px / 15–16px | 400 | normal | 1.5 |
| Section title | 18px | 600 | `-0.015em` | 1.3 |
| Group card title | 20px | 600 | `-0.02em` | 1.25 |
| Card / field heading | 13px | 600 | normal | 1.4 |
| Body and controls | 13px | 400–500 | normal | 1.4–1.55 |
| Table header | 10.5px | 600 | `0.06em` | 1.4 |
| Micro-label | 10.5px | 600 | `0.08em` | 1.4 |

Rules:

- Use the serif stack only for the page introduction and the information panel heading. It is not a second UI hierarchy.
- Uppercase micro-labels are reserved for table headers, detail section labels, and filter labels.
- Do not center-align body text except in empty states and the upload dropzone.

### 3.3 Spacing, shape, and depth

- Base unit: 4px.
- Working rhythm: 4, 8, 12, 16, 20, 24, 28, 32px. Avoid the marketing-scale 64/80px gaps.
- Card padding: 20–24px. Mobile: 18px.
- Card radius: 12px. Controls and buttons: 8px. Small chips and code: 4px. Pills: 9999px.
- Borders: 1px `--pdm-line`; dashed `--pdm-line-strong` for empty drop zones.
- Shadows: cards and rows have none. Shadows are allowed only for popovers, modals, toasts, off-canvas drawers, and the upload dropzone.
- Maximum rectangular radius is 12px. Do not introduce 16px or larger card radii.

### 3.4 Layout

| Token | Value | Use |
| --- | --- | --- |
| `--pdm-sidebar-width` | 272px | File Manager folder rail |
| `--pdm-details-width` | 340px | Details panel |
| `--pdm-admin-bar-offset` | 32px / 46px | WordPress admin bar offset |
| `--pdm-page-max` | 1200px | Content width for every non File Manager screen, left aligned |
| `--pdm-content-max` | 760px | Long-form readable width |

The File Manager fills the viewport below the WordPress admin bar. All other screens sit on the warm canvas, cancel the WordPress content padding at the left edge and share the same `--pdm-page-max` block aligned to that edge; never center a page block or give one screen its own max width. Settings keeps its controls at 720px inside the wider cards.

## 4. Components

### Page header

Markup: `admin/views/partials/page-header.php`.

- Four accent dots, 7px, in the order marigold, coral, sky, midnight.
- Page title: 40px sans with one word wrapped in `.tv-title-mark`.
- The mark is chosen per view: pass `$mstv_page_mark` with a word contained in the translated title. Without it, the longest word that is not the brand is marked, so Italian "Impostazioni TeamVault" marks "Impostazioni" rather than the brand. A single-word title marks the whole title.
- The highlight pill is flat (`--pdm-marigold`, `--pdm-peach`, `--pdm-sky-tint`, or `--pdm-coral` depending on the page accent).
- One-line serif introduction, maximum 68 characters per line.
- Actions use `$mstv_page_actions`: `id`, `label`, `style` (`primary`, `secondary`, `danger`), optional `icon`, `href` for links, `type` and `attrs` for form-backed buttons. At most one primary action is rendered; extra primary entries degrade to secondary.
- A destructive action that must post a form lives in the page body as a hidden form and is triggered with `type => 'submit'` plus `attrs => 'form="<form-id>"'`.

The title is translated as a whole and split in PHP, so no new translation strings are introduced and translators keep word order. The mark word is a substring of the translated title, never a separate string.

### Cards and panels

- `.tv-card`: white, hairline, 12px radius, 24px padding, no shadow.
- `.tv-card--paper`: quiet inset surface.
- `.tv-card--danger`: danger tint, used for the uninstall/settings danger section.
- `.tv-card--midnight`: dark information panel with white text and a light-blue link color.
- Accent cards are compact. One per screen is usually enough.

### Buttons

- Primary: blue fill, white text, 36px minimum height, 8px radius.
- Secondary: white fill, hairline border, ink text.
- Ghost: transparent, graphite text, paper hover.
- Danger filled: only for the final destructive confirmation in a modal or a details panel. In list rows and cards, use a danger-outline treatment.
- Icon buttons are 36px; 44px on coarse pointers.
- Buttons never rely on color alone: keep the label or an `aria-label`.

### Inputs

- 36px minimum height, white background, hairline border, 8px radius.
- Focus: blue border plus a 3px translucent blue ring, and a visible `focus-visible` outline.
- Checkbox rows use a paper surface, hairline border, and 8px radius so the whole row is a target.
- Search inputs may use a small inline SVG icon; it must be decorative and not replace the placeholder or label.

### Tables

- Tables stay tables. Do not convert governance data into a card list.
- Header: micro-label on `--pdm-paper-soft`, hairline bottom border.
- Rows: 12–13px, hairline separators, paper-soft hover.
- Horizontal scroll is allowed inside a bordered sheet.
- Empty tables show one centered message inside the sheet, not one empty row per column.

### Empty states

- Dashed paper panel with a peach circular icon medallion.
- One headline, one short sentence, at most one primary action.
- Empty states in the File Manager may also be drop zones; the dashed border becomes blue on hover.

### Modals, toasts, and drawers

- Backdrop: `rgba(2, 9, 58, 0.46)` for modals; `0.55` for the upload overlay; `0.92` for the document preview.
- Modal sheet: white, 12px radius, hairline border, shadow allowed.
- Toast: white, hairline border, 3px left accent, 12px radius, 240ms slide-in.
- Off-canvas drawers (details at 1360px, sidebar at 992px) may use a shadow because they float above the app. They must start below `--pdm-admin-bar-offset`.
- Reduced motion removes the slide and pop animations.

### Status pills

- Pill radius 9999px, 10–12px text, 600 weight.
- Success: upload/create. Info: download. Danger: delete. Warning: rename/move.
- Pills always include text, not only a color.

### Icons

The icon set is a curated subset of [Lucide](https://lucide.dev), an open-source icon library with rounded, consistent 24×24 stroke icons. Lucide is ISC licensed and several icons are derived from Feather (MIT); the full notice ships in `assets/icons/LICENSE`.

- **PHP**: `MSTV_Icons::svg('upload', ['size' => 18])`.
- **JavaScript**: `PDMIcons.svg('upload', 18)`.
- **CSS**: data-URI icons are reserved for CSS-only affordances (search field, empty-state medallions) and use the same Lucide paths.
- Default stroke width is `2` for UI icons and `1.5` for large empty-state or preview icons.
- Icons are decorative by default (`aria-hidden="true"`). Icon-only buttons keep their own `aria-label`; only pass a title or `aria-label` to the icon when it carries meaning on its own.
- The admin menu uses Lucide's folder glyph as a CSS mask so it inherits WordPress menu colors.
- Do not add a new inline SVG by hand. Add the icon name to `includes/class-mstv-icons.php` and `assets/js/admin-app-icons.js` from the official Lucide source, and keep the license notice intact.

## 5. Screen patterns

### File Manager

- Sidebar: white rail, brand header, search, folder tree, marigold storage card.
- Toolbar: white bar with breadcrumb, view toggle, sort/per-page controls, Export secondary, Upload primary.
- Content: warm canvas with white item sheets. Hover changes the border, not the elevation. Selected items use sky tint plus a blue border/ring.
- Details: white panel, paper preview inset, hairline detail rows, paper action footer. Destructive actions are danger-outline.
- The app remains dense and scannable; do not turn file rows into oversized marketing cards.

### Settings

- Two-column layout at 1024px and above: sticky section navigation on the left, form cards on the right.
- Each section is a white card with an anchor ID. The uninstall section is a danger tint card.
- The information panel is a midnight card below the form.
- Save actions stay in a sticky paper bar at the bottom of the form.
- On smaller screens the navigation becomes a horizontal scroll strip and cards stack.

### Activity Log

- White toolbar card with the result summary and per-page control.
- One white table sheet.
- Action chips use the functional tints.
- Pagination lives below the sheet, separated by a hairline.
- The empty state uses the standard dashed paper panel.

### Groups

- Cards in a responsive grid. Each card gets a 4px top accent that rotates through marigold, coral, sky, and midnight via `nth-child`.
- Group name at 20px; member count as a pill; Edit secondary and Delete danger-outline.
- The empty state fills the grid width with a dashed panel.

### Quotas

- Enable toggle as a paper control above the card.
- One white card containing the quota table, the add-principal row, and the sticky save bar.
- Limit inputs stay compact (96px, 72px on small screens).

### Notifications

- One white card containing the enable toggle, events, recipients, and save bar.
- Events and groups use a responsive two-column checkbox grid.
- Recipient chips are sky pills with an accessible remove button.

### Reports

- The filter panel is the one sky-tinted accent panel on the page.
- Results are a white table sheet. The initial state is a dashed empty panel with a chart icon.
- Apply is the primary action; Export CSV is secondary.

## 6. Motion

- Standard transitions: `200ms ease` for color, border, and background.
- The title mark may use a 420ms spring pop on first paint.
- Toasts slide in over 240ms.
- No looping decorative animation. The spinner is the only continuous animation and it stops under `prefers-reduced-motion: reduce`.
- Respect `prefers-reduced-motion` and `prefers-contrast: high`.

## 7. Accessibility

- Text contrast: AA minimum. The functional tint pairs above are tested.
- Focus: 2px blue outline with 2px offset on every interactive element.
- Touch: 44px minimum target on coarse pointers.
- Table headers use `th`; icons that duplicate a label are `aria-hidden`; icon-only buttons have `aria-label`.
- Do not remove the WordPress screen-reader text or skip links.
- Status is conveyed by text plus color.
- The off-canvas drawers must not cover the WordPress admin bar.

## 8. Do and do not

Do:

- Use the warm canvas and white sheets.
- Use one filled blue action per screen.
- Use hairlines instead of shadows on content.
- Use 12px card radius and 8px control radius.
- Use the serif stack only for the page introduction and information panel heading.
- Use accent hues for title marks, status pills, and one compact panel.
- Use the Lucide icon helpers instead of hand-written SVG.
- Keep tables, forms, and the File Manager dense and task-first.

Do not:

- Use a white page background with warm cards.
- Add gradients or glassmorphism.
- Add shadows to content cards.
- Use multiple chromatic filled buttons in one view.
- Use serif type for labels, navigation, buttons, or table headers.
- Use a radius larger than 12px on rectangular content.
- Introduce new copy without updating all four in-admin language maps.
- Load web fonts, images, or any external asset for decoration, including icon fonts.

## 9. Implementation notes

- Main stylesheet: `assets/css/admin.css`.
- Shared header: `admin/views/partials/page-header.php`.
- Every `tv-*` selector is scoped to `body.pdm-admin-page`, so the stylesheet cannot leak into other admin screens or themes even if WordPress loads it elsewhere.
- Icon helpers: `includes/class-mstv-icons.php` and `assets/js/admin-app-icons.js` (Lucide subset, ISC; license in `assets/icons/LICENSE`).
- Compatibility class prefix: `pdm-`. Do not rename existing classes, IDs, hooks, options, routes, or schema.
- JavaScript markup from `assets/js/admin-app-core.js` and `assets/js/admin-app-governance.js` is styled through its existing `.pdm-*` and `.mstv-*` classes. New visual work should prefer CSS over JavaScript markup changes.
- When adding a new screen, reuse `.tv-page-header`, `.tv-card`, `.pdm-btn`, `.pdm-input`, `.pdm-table`, and the functional tint tokens before introducing new components.
- Settings sections and the settings side nav share one `data-accent` value per section (`marigold`, `coral`, `sky`, `mocha`, `blue`, `saffron`, `vermillion`, `graphite`, `danger`). Add the attribute to both the nav entry in `$mstv_settings_nav` and the matching `<section>`, otherwise the two dots drift apart; `PDMAdminLayoutTest` enforces the pairing.
- Run PHP lint, the PHPUnit suite, and the JavaScript checks after any change that touches a view or the stylesheet.
