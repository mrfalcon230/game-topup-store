---
name: topup-store-design
description: Design system and build rules for the Top Up store — an Egyptian digital gift-card and game top-up storefront (PlayStation, Xbox, Steam, Google Play, Apple, Nintendo) with per-currency pricing (EGP + GCC + USD), mobile-first, Arabic RTL with English numerals. Use whenever building, restyling or reviewing any screen of the Top Up store (home, category, product, cart, checkout, account).
---

# Top Up store design system

Every number in this file is either **measured from a live storefront** or **copied from an official design-system source**. Each one is traceable in `references/evidence.md`. Nothing here is an opinion about what "looks nice".

If a value you need is missing, extend the nearest scale step — do not eyeball a new one.

Read order for a build task:
1. `references/direction.md` — the agreed Top Up look (palette, type, homepage order).
2. This file — tokens + component specs + do/don't.
3. `references/tokens.json` — machine-readable tokens (feed straight into Tailwind/CSS vars).
4. `references/evidence.md` — where each number came from, plus screenshots index.

---

## 0. What this store has to do (the job of every screen)

The buyer is on a phone, in Egypt, paying with InstaPay / Vodafone Cash / card, and is afraid of two things: **wrong region code** and **money gone with no code**. Every screen answers, above the fold:

1. What exactly am I buying, and does it work on my account/region?
2. How much in **my** currency?
3. How fast do I get the code?

If a layout choice doesn't help answer one of those three, it is decoration and it loses to the catalog.

---

## 1. Color tokens

### 1.1 What the market actually uses (measured, `getComputedStyle` on live pages)

| Store | Dominant surfaces | Text | Accent / CTA | Note |
|---|---|---|---|---|
| Eneba | `#1F0A4D` `#351183` `#4618AC` (purple stack) | `#FFFFFF` / `#B3AAC9` muted | `#FAD318` yellow, `#63E3C2` mint | dark brand world, yellow as "deal" |
| Loaded (CDKeys) | `#13122A` page, `#1B193B` card | `#FFFFFF`, `#D0CFF6` muted | `#31AF7C` green button | near-black navy + one green |
| G2A | `#FFFFFF` page, `#F5F5F5` surface | `#0A0A0A`, `#404040` | `#0868F3` blue | light, extremely high contrast |
| Instant Gaming | `#101010` `#323232` | `#FFFFFF`, `#A8A8A8` | orange/red CTA, `#FF3235` warning | dark + warm accent |
| Kinguin | `#FFFFFF` page | `#272727`, `#424242` | `#FB8E31` / `#FF6C00` orange | orange badge + orange CTA |
| Noon (AR) | `#FFFFFF`, `#F7F8FA` | `#404553` body, `#101628` heading | `#0057FF` blue | Arabic RTL, yellow brand header |
| Apple | `#F5F5F7`, `#000` | `#1D1D1F` | `#0071E3` | two-tone only |
| Stripe | `#FFFFFF`, `#F8FAFD` | `#061B31`, `#50617A` | `#533AFD` | purple CTA, restrained |

Rule that falls out of the whole set: **one neutral world + one accent + one "deal" color, never three competing accents.** Stores that look expensive use ≤2 saturated hues on a page; the cheap-looking ones spray brand colors across badges, banners and buttons.

### 1.2 Top Up theme (proposed — see `direction.md` for the reasoning)

```css
--ink-900:#0A0C12;  /* page background, dark */
--ink-800:#12151F;  /* surface / section */
--ink-700:#171B28;  /* card */
--ink-600:#232838;  /* border / divider */
--ink-500:#2E3547;  /* hover border, disabled fill */

--text-hi:#F5F7FA;      /* primary text, prices */
--text-mid:#A7B0C0;     /* secondary, labels */
--text-low:#6C7689;     /* strikethrough compare-at, meta */

--brand-500:#2B5CFF;    /* primary CTA */
--brand-600:#1F49D6;    /* CTA hover */
--brand-050:#E8EEFF;    /* brand tint on light surfaces */

--deal-500:#FF6A2B;     /* discount badge, countdown */
--deal-600:#E2551A;

--ok-500:#12B76A;       /* instant / in stock */
--warn-500:#F5A524;     /* region mismatch, low stock */
--err-500:#E5484D;      /* failed / unavailable */

--surface-light:#FFFFFF;  /* light sections, receipt/checkout panels */
--surface-light-alt:#F5F7FA;
```

Rules:
- Discount badge = `--deal-500` **fill, white text**. Compare-at price = `--text-low` with `line-through`. Saving is never green (green is reserved for "instant/in stock").
- Only the primary action is `--brand-500`. Everything else is ghost/outline.
- On dark surfaces, elevation is expressed with `--ink-600` border + soft shadow, not with a lighter fill alone (Loaded and Instant Gaming both do border-first elevation).

---

## 2. Type tokens

### 2.1 Reference numbers (from the design systems themselves)

- **Apple HIG (iOS)**: body 17pt / leading 22, headline 17 semibold, title3 20, title2 22, title1 28, large title 34 / 41. Minimum legible size iOS 11pt. Source: `developer.apple.com/design/human-interface-guidelines/typography`.
- **Material 3 type scale** (rem): display-l 3.5625/4, headline-l 2/2.5, headline-m 1.75/2.25, headline-s 1.5/2, title-l 1.375/1.75, body-l 1/1.5, body-m 0.875/1.25, body-s 0.75/1, label-l 0.875/1.25, label-m 0.75/1. Source: `material-components/material-web` tokens (`v0_192/md-sys-typescale.scss`).
- **Shopify Polaris**: 11 / 12 / 13 / 14 / 16 / 18 / 20 / 22 / 24 / 30 / 32 / 36 / 40 px; weights 450 / 550 / 650 / 700; tracking −0.54 … 0. Source: `@shopify/polaris-tokens@9.4.2`.
- **IBM Carbon**: scale 12 / 14 / 16 / 18 / 20 / 24 / 28 / 32 / 36 / 42 / 48 / 54 / 60 / 68 / 76 / 84 / 92 / 102 / 112 px. Source: `@carbon/type@11.73.0`.
- **Storefront reality**: body 14–16px everywhere (Noon body 14, G2A body 14, Loaded 16); product H1 21–34px (IG 21, Loaded 22, Kinguin 24, G2A 34); price 22–26px bold (Loaded 22, G2A 26).

### 2.2 Top Up type scale (mobile-first, 8 steps, no more)

| Token | Size / line-height | Weight | Use |
|---|---|---|---|
| `display` | 32 / 38 | 700 | page hero, campaign headline (mobile: 28/34) |
| `h1` | 24 / 30 | 700 | product name, section head |
| `h2` | 20 / 26 | 600 | card group titles, checkout section |
| `price-lg` | 24 / 28 | 700, tabular | product page price |
| `price` | 18 / 22 | 700, tabular | card price |
| `body` | 16 / 24 | 400 | default body, form inputs |
| `body-sm` | 14 / 20 | 400 | card meta, region line, help text |
| `label` | 13 / 18 | 600, +0.2px tracking | badges, buttons, chips, breadcrumbs |

Hard rules: never more than **3 type sizes inside one card** (measured offenders: Kinguin and Eneba cards run 5–6). Numerals always `font-variant-numeric: tabular-nums`.

### 2.3 Fonts

- **Arabic UI**: `IBM Plex Sans Arabic` (400/500/600/700), fallback `Cairo`, then `Tahoma`. Noon ships `NoontreeCurrency, Cairo, Tahoma` — Cairo is the proven Arabic web font in this market, so it must be the fallback, not an afterthought.
- **Latin / numerals**: `Inter` (400/500/600/700). Polaris and Loaded both build on Inter; it pairs cleanly with Plex Arabic because the x-heights are close.
- **Price numerals**: Latin digits, tabular, always with the currency code (`EGP 1,250` / `1,250 EGP`), never a bare number.
- Weights: Arabic needs **600 minimum** for headings (Arabic strokes are thinner than Latin at the same weight); body Arabic 400 at 16px minimum, never 14px for paragraphs.

---

## 3. Space, radius, shadow, motion

### 3.1 Spacing scale (4px base — Polaris 4/8/12/16/20/24/32/40/48/64, Carbon 2/4/8/12/16/24/32/40/48/64/80/96/160, Atlassian 2/4/6/8/12/16/20/24/32/40/48/64/80)

```css
--sp-1:4px;  --sp-2:8px;  --sp-3:12px; --sp-4:16px;
--sp-5:20px; --sp-6:24px; --sp-8:32px; --sp-10:40px;
--sp-12:48px; --sp-16:64px;
```

Layout rules measured from the stores that look right:
- Card internal padding 12–16px (mobile 12, desktop 16).
- Grid gap 8–12px mobile, 16px desktop.
- Section vertical rhythm 32px mobile / 48–64px desktop.
- Page side padding 16px mobile (Noon 16, G2A 16), max content width 1200–1280px desktop.

### 3.2 Radius

Measured: G2A 6/8/16, Loaded 3/6/8/9999, Kinguin 2/10/15, Noon 10/12/16/999, Stripe 4/6, Apple 980/999 (pills only).
M3 shape: xs 4, sm 8, md 12, lg 16, xl 28, full 9999. Polaris: 2/4/6/8/12/16/20/30/9999.

Top Up: `--r-sm:8px; --r-md:12px; --r-lg:16px; --r-full:9999px`. Cards `12`, sheets/modals `16` top only, buttons `12` (not full pills — pills read casual, and this is a money screen), chips `--r-full`.

### 3.3 Elevation (Polaris, real values)

```
shadow-100: 0 1px 0 0 rgba(26,26,26,.07)
shadow-200: 0 3px 1px -1px rgba(26,26,26,.07)
shadow-300: 0 4px 6px -2px rgba(26,26,26,.20)
shadow-400: 0 8px 16px -4px rgba(26,26,26,.22)
shadow-500: 0 12px 20px -8px rgba(26,26,26,.24)
```
M3 elevation dp: 1 / 3 / 6 / 8 / 12.
On the dark theme use `shadow-400` only for sticky bars and sheets; cards get a `1px solid var(--ink-600)` border instead of a shadow.

### 3.4 Motion

- Hover/press: 120–150ms `ease-out`.
- Sheet/accordion: 200ms `cubic-bezier(.2,0,0,1)`.
- Never animate price, never animate layout on scroll, respect `prefers-reduced-motion`.
- Micro-interactions worth having (all seen on the good stores): add-to-cart → button becomes a 2s "added ✓" state; discount badge pulses once on load, not looping; sticky bar slides up only after the buy box scrolls out.

---

## 4. Component specs

### 4.1 Header
- **Mobile**: one 56px row — menu, logo, search icon, cart (with count badge). Search opens a full-screen sheet, it does not sit inline. (G2A, Kinguin and Noon all do this; Eneba keeps an inline search and loses 20% of the first viewport.)
- **Desktop**: two rows max — row 1 = logo, search (flex-1, 40px tall), currency/language, wishlist, cart, account; row 2 = category strip. (Eneba is exactly this; G2A adds a promo bar above, which is fine only if dismissible.)
- Currency + language selector lives in the header, always visible, showing both (`Arabic · EGP`). Eneba shows `English EU | EGP` top-right — this is the single cheapest trust win for a multi-currency store.
- Sticky on scroll; shrink to 48px and hide row 2 after 120px of scroll.

### 4.2 Product card (the most important component)
Required order inside the card, top to bottom:
1. Art, `aspect-ratio: 1/1`, `object-fit: contain` on a **neutral** panel (never tint the art background).
2. Discount badge top-start corner: `-25%`, `--deal-500`, radius `--r-sm`, 12px bold, 4px/6px padding.
3. Title, 2 lines max, `body-sm` 14/20 weight 600, `line-clamp:2`.
4. Platform/region line: platform icon 16px + region flag 14px + `US` / `EG` text, `label` 13px, `--text-mid`.
5. Price row: current price `price` 18/700 tabular + compare-at `body-sm` `--text-low` line-through, on the same baseline.
6. Stock/instant line: `Instant delivery` with a `--ok-500` dot, or `Out of stock` in `--text-low`.

Measured proof this is what the good ones do: Kinguin card = badge `-14%`, price `$95.68`, compare `$111.05` with an info icon; Loaded = `13% Off` chip + `$69.99`; Instant Gaming = `-32%` + `$40.52`. Cards missing the compare-at price look like a catalog; cards with it look like a deal.

Do **not** put: star ratings inside the card (Kinguin's ratings on the card add noise; ratings belong on the product page), more than one CTA, or hover-only information on mobile.

### 4.3 Price block (product page)
```
[compare-at: strikethrough, --text-low, 14px]
[price: 24–28px, 700, tabular, --text-hi]   [-25% badge: --deal-500]
[per-currency line: "≈ 1,250 EGP" secondary, only when the display currency ≠ EGP]
```
- Show **all** currencies the backend sends (`prices[]`) as a segmented control or a select — never convert client-side.
- If `discount_percent` exists for that currency, the badge uses that exact number. Never recompute a percentage in the UI.
- `compare_at_price_formatted` renders only when it is strictly greater than `formatted`.

### 4.4 Buttons

| Variant | Spec | Use |
|---|---|---|
| Primary | `--brand-500` fill, white, 600, 16px, height 48 (mobile 52), radius 12, padding 0 20px, full-width on mobile | add to cart / pay |
| Secondary | transparent, `1px solid --ink-600`, `--text-hi` | "buy as gift", "view offers" |
| Tertiary | text only, `--brand-500` | "how to activate" |
| Danger | `--err-500` outline | cancel/remove |

States, all four required: hover (darken 8%), active (scale .99, darken 12%), focus-visible (2px `--brand-050` ring + 2px offset), disabled (`--ink-500` fill, `--text-low`, `cursor:not-allowed`, no shadow). Loading = inline 16px spinner + label "Working…", width locked so the button doesn't jump.
Minimum target 44×44 (Apple HIG 44pt, Material 48dp).

### 4.5 Badges & chips
- Discount badge: fill `--deal-500`, white, 12/600, radius 8, never outlined, never a gradient.
- Status chip (instant/stock): `--ok-500` at 12% alpha fill + `--ok-500` text + 6px dot.
- Region chip: flag emoji 14px + ISO code, `--ink-700` fill, `--text-mid` text, radius full. Kinguin and G2A both put region eligibility **above** the price; it is the category's #1 objection.

### 4.6 Forms (checkout)
- Labels above inputs, 13/600 `--text-mid`; inputs 48px tall, `--ink-800` fill, `1px --ink-600`, radius 12, 16px text (16px prevents iOS zoom).
- Errors: `--err-500` 1px border + 13px message under the field, never a toast alone.
- Payment methods as a 2-column radio-card grid with the provider logo, 64px tall, selected = `--brand-500` 2px border + check.
- One column, full width, no multi-column address forms on mobile.

### 4.7 Footer
4 groups max on mobile (accordion), 4 columns on desktop: Store / Help / Legal / Contact. Payment logos row + one line of trust copy. Keep it dark (`--ink-800`), 13px text, 32px padding.

---

## 5. Mobile behaviour (where this store is won)

Measured, not assumed:
- **Sticky buy bar** (Noon): price + primary CTA pinned to the bottom, appears after the buy box leaves the viewport, 64px tall + safe-area inset.
- **Bottom tab bar** (Noon): 5 items max, 24px icons + 11px labels, RTL order mirrored (Home on the right).
- **Icon-only header** (G2A, Kinguin): logo + search + cart + account, no text nav.
- **Stack order on product** (Kinguin, G2A): art → title → region → price → CTA → details. Never put the description before the CTA.
- **2-column product grid** at 390px (both Noon and Eneba), gap 8px, card width ~171px.
- Eneba's mobile home spends the entire first viewport on a promo carousel — do not copy this. First viewport must contain a search/quick-pick row and the first row of cards.

---

## 6. Arabic / RTL rules

- `dir="rtl"` on `<html>`; use logical properties (`margin-inline`, `padding-inline`, `inset-inline-start`) — never `left/right` in components.
- Mirror icons that carry direction (arrows, chevrons, "back"); do **not** mirror logos, platform icons, clocks, or the shopping cart.
- Latin brand names inside Arabic sentences: keep LTR run with `unicode-bidi: isolate` (PlayStation, Steam, Xbox).
- Numbers stay Latin (`1,250`) with Arabic currency label (`EGP`) — Noon does exactly this and it is what Egyptians read fastest.
- Line-height for Arabic 1.7–1.8 (Latin 1.5). Arabic at 16px needs ~28px line-height to not look cramped.
- No letter-spacing on Arabic text (kills the joins). Tracking tokens apply to Latin only.
- Prices and discount badges: keep the numeral block visually isolated so a mixed line doesn't reorder.

---

## 7. Page recipes

### 7.1 Home (mobile order)
1. Header (56) + search entry.
2. Quick-pick platform row: horizontal scroll, 72px tiles (PlayStation / Xbox / Steam / Google Play / Apple / Nintendo / gift cards).
3. "Today's deals" — 2-up cards, discount badge, countdown chip.
4. Category shelves: "PlayStation cards" → 6 cards + "See all".
5. Trust strip: 3 items — Instant delivery / Secure payment / WhatsApp support.
6. Denominations row (500/1000/2000 EGP) as chips for the top 3 brands.
7. Footer accordion.

### 7.2 Product
Breadcrumbs (13px, `--text-mid`) → art (square, full-width mobile) → title H1 → region + platform chips → price block → primary CTA → "How to use" 3 steps → accordion (Details / Refunds / Questions) → related cards.
Above the CTA, one line of hard facts: `Digital code · Instant delivery · Valid in Egypt`.

### 7.3 Cart
Row = 56px art + title (2 lines) + region + qty stepper (− / value / +) + line price; swipe or a clear × to remove; sticky summary (subtotal, fees, total) + primary CTA; empty state with 3 product suggestions.
**Not captured in this research** (would have required adding items to live carts) — see "Open items" in `evidence.md`.

---

## 8. Do / Don't (all derived from the measured set)

**Do**
- Show region eligibility above the price (G2A "Can be activated in United States", Kinguin "CAN BE ACTIVATED IN: UNITED STATES").
- Show compare-at price + real discount % on every card (Kinguin, Loaded, IG, Eneba all do).
- Show a delivery promise in the buy box (IG "In stock · Digital download", Loaded "Instant delivery").
- Show a trust line near the CTA (Kinguin "YOUR TRANSACTION IS SECURE", G2A seller rating "98.72% of 183,843 ratings").
- Keep one accent per screen; the second accent is only for the deal badge.
- Use a 12px radius system on money surfaces; pills only for chips.
- Keep the currency + language switch in the header, always visible.

**Don't**
- Don't put 4–5 competing brand colors on one page (Eneba's purple + mint + yellow + red + green banner stack is the clearest "loud" example — it works for them as a marketplace, it will read as cheap for a focused store).
- Don't use a full-viewport hero carousel on mobile.
- Don't use gradients behind product art; the art is already colorful.
- Don't put more than 3 type sizes in a card.
- Don't hide the price behind a hover or a "see price" link.
- Don't use green for savings (green = instant/in stock in this category).
- Don't ship a card without a stock/unavailable state — IG's "This product is NOT AVAILABLE in your country" bar exists because the alternative is a support ticket.
- Don't rely on CSS-only quality: Jumia's product page with CSS blocked is the reminder that structure (semantic order, real text) has to survive.

---

## 9. Quality checklist before showing a screen

- [ ] First viewport on 390×844 answers: what, how much in EGP, how fast.
- [ ] Every price shows currency; compare-at only when greater.
- [ ] Discount % comes from `discount_percent`, not from UI math.
- [ ] Region/eligibility visible before the CTA.
- [ ] All four button states + loading + disabled exist.
- [ ] 44px minimum targets; sticky bar doesn't cover the footer CTA.
- [ ] Arabic line-height ≥1.7; no letter-spacing on Arabic; logical properties only.
- [ ] ≤2 saturated hues + one deal color on the screen.
- [ ] Cards: 3 type sizes max, art on neutral background, 2-line title clamp.
- [ ] Focus rings visible; contrast ≥4.5:1 for body, ≥3:1 for large text.

---

## 10. Sources

| What | Where |
|---|---|
| Apple HIG type sizes/weights | `developer.apple.com/design/human-interface-guidelines/typography` |
| Material 3 type scale, shape, elevation | `github.com/material-components/material-web` → `tokens/versions/v0_192/md-sys-typescale.scss`, `md-sys-shape.scss`, `md-sys-elevation.scss` |
| Polaris space/type/radius/shadow/breakpoints | `@shopify/polaris-tokens@9.4.2` (npm) |
| Carbon spacing + type scale | `@carbon/layout@11.65.0`, `@carbon/type@11.73.0` (npm) |
| Atlassian space + radius | `@atlaskit/tokens@20.17.0` (npm) |
| Stripe appearance defaults | `docs.stripe.com/elements/appearance-api` (`colorPrimary #0570de`, `colorText #30313d`, `colorDanger #df1b41`, `spacingUnit 2px`, `borderRadius 4px`) |
| Storefront measurements | `references/evidence.md` + `shots/` |
