# Top Up — design system

The single reference for tokens. Every new screen takes from here, and no spacing or type size is written by hand in a view.

## 1. Color

Green is **not** the surface color. The surface is neutral, and green is a pulse in a few places.

| Token | Value | Use |
|---|---|---|
| `--n-0` | `#FFFFFF` | highest surface (a card on a background) |
| `--n-25` | `#FCFCFD` | page surface |
| `--n-50` | `#F7F8FA` | flat surface / table header |
| `--n-100` | `#EFF1F4` | divider borders |
| `--n-200` | `#E3E6EB` | element borders |
| `--n-300` | `#CBD1D9` | strong borders |
| `--n-500` | `#6E7683` | secondary text |
| `--n-700` | `#3A4048` | primary text |
| `--n-900` | `#14181D` | headings |
| `--brand-50` | `#EAF4EE` | active-state background |
| `--brand-100` | `#D2E8DB` | |
| `--brand-300` | `#7DBE9A` | |
| `--brand-500` | `#2E7D51` | the CTA accent |
| `--brand-600` | `#1F6B43` | CTA hover |
| `--brand-700` | `#14532D` | the dark surface and the active item (the original brand color) |
| `--brand-800` | `#0F3D22` | |
| `--brand-900` | `#0A2A17` | |
| `--success` | `#1B7F5A` | |
| `--warning` | `#B26B00` | |
| `--danger` | `#B42318` | |

Surface tokens (they matter more than color):

```
--surface:        var(--n-25);   /* the background */
--surface-card:   var(--n-0);    /* the card */
--surface-raised: var(--n-0);    /* a card on a card, with a shadow */
--surface-sunken: var(--n-50);   /* table header, fields, inner block */
--border:         var(--n-200);
--border-subtle:  var(--n-100);
--muted:          var(--n-500);
```

## 2. Spacing — a 4-point scale

```
--sp-1: 4px   --sp-2: 8px   --sp-3: 12px  --sp-4: 16px
--sp-5: 20px  --sp-6: 24px  --sp-8: 32px  --sp-10: 40px
--sp-12: 48px --sp-16: 64px --sp-20: 80px --sp-24: 96px
```

Usage rules:
- Inside an element: 4/8/12.
- Between elements in the same card: 16.
- Between cards: 24.
- Between sections: 48–64.
- No value outside the scale.

## 3. Type — six levels

| Level | Size / line | Weight | Use |
|---|---|---|---|
| `display` | 32 / 44 | 700 | page title |
| `h2` | 22 / 32 | 700 | section title |
| `h3` | 17 / 26 | 600 | card title |
| `body` | 15 / 26 | 400 | body text |
| `label` | 13 / 20 | 500 | field or cell label |
| `caption` | 12 / 18 | 500 | helper text, timestamp |

No other size. Numbers are always `tabular-nums`.

## 4. Radius — three levels

```
--r-sm: 6px;    /* badges, small inputs */
--r-md: 10px;   /* cards, buttons */
--r-lg: 16px;   /* large blocks, images */
```

## 5. Shadows — three levels

```
--sh-1: 0 1px 2px rgba(16,24,40,.05);                          /* flat card */
--sh-2: 0 4px 12px -2px rgba(16,24,40,.08), 0 2px 4px -2px rgba(16,24,40,.06);  /* raised card */
--sh-3: 0 16px 40px -12px rgba(16,24,40,.18);                  /* overlay / drawer */
```

Rule: the default card is `--sh-1` plus `--border-subtle`, and the raised one is `--sh-2` with no border. One shadow on everything is not allowed.

## 6. Shapes — one card for everything is not allowed

The dashboard carries **at least three different shapes**:

1. **Stat card**: a small label + a large number + a colored delta against the previous period + a small 7-day sparkline. The number and delta share a line, and the sparkline sits in the corner.
2. **Block**: a wider block with no border (chart, list, table) — a header with a title and an action, content, and a designed empty state.
3. **Row**: a row in a table or list — 56 high, a first cell carrying identity (avatar/icon), secondary cells in `caption`, and a state on the right.

## 7. States — mandatory for every block

- **loading**: a skeleton at the content's own measurements (not a spinner).
- **empty**: a 24 icon in a `--surface-sunken` circle + a title + a line + one action.
- **error**: the same block with a `--danger` border and a 4% `--danger` background + a retry button.

## 8. Footer

Not four equal columns. The order:
1. **A brand block** with more width (40%): the mark + one line about the store + a contact route + an "instant delivery" badge.
2. **Two link columns** (store / help) in `label` type with uppercase `caption` headings.
3. **A payment block** at the end: gateway icons + the guarantee line.
4. A thin bottom bar: copyright + language + currency.

## 9. Icons

Three weights only: 16 (inside text or a small button), 20 (default), 24 (section header). The same `stroke-width` of 1.75 for every weight. Mixing two icon sets is not allowed.

## 10. 390 is not a shrunken copy

- Cards become a single column, and the numbers stay large.
- Tables become card rows (label above value), not a horizontal scroll.
- The drawer becomes a bottom sheet.
- Spacing drops one step (24 → 16), no further.
