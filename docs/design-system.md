# Design System — WooCommerce AI Store Copilot Admin UI

This document describes the tokens, components, and implementation rules used by the
plugin's admin interface. Follow it when adding screens, fields, or actions so the UI
stays consistent with the rest of the plugin and never leaks into WordPress admin.

## 1. Stack and build

| Layer | Choice |
| --- | --- |
| UI library | React via `@wordpress/element` (no second React copy is bundled) |
| Language | TypeScript (strict, `tsc --noEmit`) |
| Styling | Tailwind CSS 3.4 with `wac-` prefix, preflight disabled |
| Primitives | shadcn-style wrappers over Radix AlertDialog, DropdownMenu, Progress, Tooltip |
| Icons | `lucide-react` (16 px inline, 20 px in navigation) |
| Bundler | Vite 8 library mode (IIFE) + pnpm lockfile |
| Output | `assets/admin/build/index.js`, `index.css`, `index.asset.php` |

Vite externalizes `@wordpress/element`, `@wordpress/api-fetch`, and `@wordpress/i18n`
to `wp.element`, `wp.apiFetch`, and `wp.i18n`. The external matcher matches exact
package paths (`/node_modules/<pkg>/`) so helper packages such as
`react-remove-scroll` are bundled instead of being mapped to `wp.element`.

Commands:

```bash
pnpm install --frozen-lockfile
pnpm build        # production bundle + index.asset.php
pnpm typecheck    # TypeScript check
php bin/make-pot.php     # regenerate languages/woo-ai-copilot.pot
php bin/build-zip.php    # build dist/woo-ai-copilot-1.0.0.zip
```

The admin page loads the bundle only on the plugin screen, using dependencies and the
content-hash version emitted in `index.asset.php`.

## 2. Scoping rules

Everything is scoped to `#wac-admin-root`:

- Tailwind runs with `prefix: 'wac-'` and `important: '#wac-admin-root'`.
- Tailwind preflight is disabled; `styles/base.css` provides a scoped reset.
- Tailwind's `container` plugin is disabled; `.wac-container` is defined in `base.css`.
- `postcss.config.cjs` rewrites Tailwind's global `*, ::before, ::after, ::backdrop`
  variable defaults to `#wac-admin-root` descendants, and scopes standalone
  `::backdrop` selectors.
- Every selector in `index.css` starts with `#wac-admin-root` (verified by the browser
  suite).
- CSS variables use the `--wac-*` prefix and are defined only on `#wac-admin-root`.
- Radix portals mount into `#wac-admin-root` through `getPortalContainer()`
  (`src/lib/portal.ts`), never directly into `document.body`.

### Class naming

- Utilities: `wac-<utility>`, e.g. `wac-flex`, `wac-rounded-md`, `wac-text-sm`.
- Variants come **before** the prefix: `hover:wac-bg-accent`,
  `focus-visible:wac-ring-2`, `md:wac-grid-cols-2`, `data-[state=open]:wac-bg-accent`.
- Never write `wac-hover:...`, `wac-md:...`, or `wac-wac-...`.
- Use `cn()` (`src/lib/cn.ts`) for conditional classes; it configures
  `tailwind-merge` with the `wac-` prefix.
- Component-owned marker classes (`wac-card`, `wac-badge`, `wac-table`, `wac-tabs`,
  `wac-tab`, `wac-live`) may be used alongside utilities.

## 3. Tokens

Tokens live in `assets/admin/src/styles/tokens.css`. Light mode only; a commented dark
palette is prepared for future activation. Use semantic tokens rather than raw hex
values in components.

### Color

| Token | Value | Typical use |
| --- | --- | --- |
| `--wac-background` | `#FAFAFA` | Page background, input background |
| `--wac-foreground` | `#171717` | Primary text |
| `--wac-card` / `--wac-card-foreground` | `#FFFFFF` / `#171717` | Cards, menus, dialogs |
| `--wac-primary` | `#2563EB` | Primary actions, active tabs, focus ring |
| `--wac-primary-hover` | `#1D4ED8` | Primary hover |
| `--wac-primary-foreground` | `#FFFFFF` | Text on primary |
| `--wac-primary-soft` / `--wac-primary-soft-foreground` | `#DBEAFE` / `#1E40AF` | Informational chips/banners |
| `--wac-secondary` / `--wac-muted` / `--wac-accent` | `#F4F4F5` | Neutral fills and hover surfaces |
| `--wac-muted-foreground` | `#525252` | Secondary text, help text, placeholders |
| `--wac-border` | `#E5E5E5` | Card borders, dividers |
| `--wac-input` | `#CBD5E1` | Form control borders |
| `--wac-ring` | `#2563EB` | Focus ring |
| `--wac-destructive` (+ `-hover`, `-soft`, `-border`) | `#DC2626` etc. | Errors, destructive actions |
| `--wac-success` (+ `-soft`, `-border`) | `#15803D` etc. | Healthy/positive statuses |
| `--wac-warning` (+ `-soft`, `-border`) | `#B45309` etc. | Warnings/attention statuses |

Tailwind exposes these as `bg-background`, `text-foreground`, `bg-card`,
`text-muted-foreground`, `border-border`, `bg-primary`, `bg-destructive-soft`, etc.
(in use they always carry the `wac-` prefix).

### Typography

- Font stack: system UI stack (`--wac-font-sans`); mono stack for code/diffs.
- Base: 14 px, line-height 1.5.
- Scale tokens: `sm` 12 px, `base` 14 px, `lg` 16 px, `xl` 18 px, `2xl` 24 px,
  `3xl` 30 px.
- Page heading: 24 px semibold (`text-2xl`).
- Section/card heading: 18 px semibold (`text-xl`, used by `CardTitle`).
- Labels and help text: 12–14 px; secondary text uses `text-muted-foreground`.

### Spacing, radius, elevation

- 4 px spacing scale; page horizontal padding uses `wac-px-page` (24 px).
- Card padding uses `wac-p-card` (20 px).
- Radius: `--wac-radius: 8px` (`rounded-lg`), controls use `rounded-md` (6 px).
- Control height: buttons and inputs/selects are 36 px (`h-9`); small buttons are
  32 px (`h-8`); icon buttons are 36 × 36 px.
- Shadows are minimal: `shadow-sm` on cards, `shadow-md` only on popovers/dialogs.

## 4. Layout patterns

- Keep the WordPress admin sidebar/top bar. The app mounts inside `#wac-admin-root`
  as an embedded page (`.wac-container wac-mx-auto wac-max-w-7xl wac-px-page wac-py-6`).
- Header: page title (h1, 24 px semibold) with a short description.
- Primary navigation: horizontal tabs (`.wac-tabs` with `role="tablist"`), each with a
  16 px Lucide icon, `role="tab"`, `aria-controls`, roving `tabIndex`, and Arrow/Home/End
  keyboard support. Hash deep links (`#health`, `#settings`) are preserved.
- Settings uses a second level of section tabs (Provider, Budgets, Brand voice,
  Privacy): all panels stay mounted (`hidden` on inactive panels) so unsaved edits are
  kept while switching tabs. A single persistent action bar holds **Test Connection**
  and **Save Settings**.
- Stat/content grids: 3 columns on desktop, 2 at tablet (`md`), 1 on mobile.
- One live region per page (`.wac-live`, `role="status"`, `aria-live="polite"`) for
  announcements such as saves, copies, and approvals.

## 5. Components

All primitives live in `assets/admin/src/ui/` and are re-exported from `ui/index.ts`.

### Button

```tsx
<Button variant="primary" size="default">Save Settings</Button>
<Button variant="outline" size="sm">Approve</Button>
<Button variant="ghost" size="icon" aria-label="More actions"><MoreHorizontal /></Button>
```

- Variants: `default` (neutral), `primary`, `destructive`, `outline`, `ghost`, `link`.
- Sizes: `default` (36 px), `sm`, `lg`, `icon`.
- Include an accessible name for icon-only buttons.

### Card

`Card`, `CardHeader`, `CardTitle`, `CardDescription`, `CardContent`, `CardFooter`.
Cards use `bg-card`, 1 px `border-border`, `rounded-lg`, `shadow-sm`, 20 px padding.
Use `CardTitle` for section headings (18 px semibold) and `CardDescription` or a
paragraph for supporting text.

### Forms

- `Label` associates with controls via `htmlFor` (or wraps them).
- `Input` and `Select` are 36 px tall, bordered with `border-input`, and use the shared
  focus ring. Prefer the styled native `<select>` (`Select`) for ordinary choice lists;
  use a Radix primitive only when advanced behavior (typeahead, custom rendering) is
  required.
- `Checkbox` is a styled native checkbox (`accent-primary`, 16 px). Avoid duplicate
  `id` attributes on checkboxes unless a unique id is generated.
- Help text uses `.wac-field-help` with `text-muted-foreground` and links via
  `aria-describedby` where appropriate.
- Keep existing element IDs and label text: automation and saved user expectations
  depend on IDs such as `wac-provider`, `wac-model`, `wac-settings-tab-*`, and
  `wac-settings-section-*`.

### Badge

Status pills: `default`, `secondary`, `destructive`, `outline`, `success`, `warning`.
Use soft colors for non-critical statuses and reserve solid destructive styling for
errors.

### Table

Use `table.wac-table wac-w-full wac-text-sm` inside `wac-overflow-x-auto`. Header cells
use `text-muted-foreground` medium text and a bottom border. Tables that can grow
should provide search, sorting where useful, pagination, skeleton loading rows, and a
clear empty state ("No items found."). Keep server-side API behavior unchanged.

### Alert and Skeleton

- `Alert` (`variant="default" | "destructive" | "success" | "warning"`) for inline
  messages. Use `role="alert"` for errors where appropriate.
- `Skeleton` blocks (`wac-animate-pulse`, `bg-muted`, rounded) are shown while data
  loads; replace them with content or an empty state when loading finishes.

### AlertDialog / ConfirmDialog

`ConfirmDialog` is the accessible replacement for `window.confirm()`:

```tsx
<ConfirmDialog
  open={confirmItem !== null}
  onOpenChange={(open) => !open && setConfirmItem(null)}
  title={__('Confirm Rollback', 'woo-ai-copilot')}
  description={__('This overwrites the current value.', 'woo-ai-copilot')}
  confirmLabel={__('Roll back', 'woo-ai-copilot')}
  cancelLabel={__('Cancel', 'woo-ai-copilot')}
  onConfirm={handleRollback}
  destructive
/>
```

It uses a Radix `alertdialog` (focus is moved inside, Escape and Cancel close it, and
focus returns to the opener). The portal is confined to `#wac-admin-root`.

### DropdownMenu and Tooltip

- `DropdownMenu` wraps Radix DropdownMenu with `wac-` styled content. Use it for
  secondary row actions (for example copy-before/copy-after in the queue). It closes on
  Escape and returns focus to its trigger.
- `SimpleTooltip` wraps Radix Tooltip for short supplementary hints. Do not put
  essential or interactive content in a tooltip.

### Progress

`Progress` wraps Radix Progress (`role="progressbar"`, `value` 0–100) and is used for
usage/budget meters.

## 6. Accessibility checklist (WCAG 2.1 AA)

- Every control has a visible label; icon-only buttons have `aria-label`.
- Tabs use `role="tablist"`, `role="tab"`, `role="tabpanel"`, `aria-selected`,
  `aria-controls`, `aria-labelledby`, and roving `tabIndex`; arrow keys move between tabs.
- Dialogs use `role="alertdialog"` with a title and description, trap focus, close on
  Escape, and restore focus to the trigger.
- Menus close on Escape and restore focus.
- A polite live region announces asynchronous results.
- Focus is always visible (`:focus-visible` ring, 2 px offset).
- Do not rely on color alone for status; pair color with text or an icon.
- `prefers-reduced-motion` reduces animations and transitions to near-zero.
- Interactive targets are at least 36 px tall on pointer devices.

## 7. Internationalization

- Use `__()`, `esc_html__()`, `_n()`, etc. from `@wordpress/i18n` in TS/TSX and
  WordPress's PHP functions in PHP, always with the `woo-ai-copilot` text domain.
- Add translator comments for placeholders (`/* translators: %s: ... */`).
- Regenerate the template with `php bin/make-pot.php` after changing strings. The
  extractor covers PHP via `token_get_all` and TS/TSX via a quote-aware scanner; it
  requires only PHP CLI.

## 8. Adding or changing UI

1. Reuse an existing primitive from `ui/`; extend it with a variant instead of
   restyling ad hoc in pages.
2. Use semantic tokens and `wac-` utilities; do not add raw colors or unscoped CSS.
3. Confirm the class ordering rules (variant prefix first) and run `pnpm typecheck` and
   `pnpm build`.
4. Keep existing REST endpoints, permissions, IDs, and accessible names intact.
5. Check the browser suites (tabs, dialogs, queue search, style scoping, responsive
   grids, console/network) and confirm no CSS/portal leakage.
6. Update `languages/woo-ai-copilot.pot` and, for user-facing behavior, `readme.txt`,
   `CHANGELOG.md`, and `docs/index.html`.
