# Evidence log — what was inspected, what was measured, what failed

Date: 24 Dec 2026. All measurements taken with `getComputedStyle` on the live DOM of the page named, at 1512×900 (desktop) and 390×844 (mobile), unless stated.

Screenshots for every row marked captured are in `shots/`.

## 1. Key / gift-card stores

### Eneba — eneba.com (desktop + mobile captured)
Pages: home, `store/gaming-gift-cards`, product `steam-gift-card-steam-gift-card-5-usd-steam-key-egypt`.
- Font: **Metropolis** (400/600/800) + Metropolis Mono, one family only.
- Colors: page `#1F0A4D`, surfaces `#351183` / `#4618AC`, mint `#63E3C2`, yellow `#FAD318`, muted text `#B3AAC9`.
- Radii: `5px` dominant, plus `5px 5px 0 0` / `0 0 5px 5px` asymmetric card corners.
- H1 26px/700, line-height 32.5. Header = 2 rows (logo+search+actions, then category strip) + a promo strip.
- Product page keeps a **white content panel inside the purple shell** — the buy area is light while the brand chrome is dark.
- Mobile home: a promo carousel + 4 banner tiles consume the whole first viewport; catalog starts below the fold. Countdown "CHRISTMAS SALE 06 11 17 50" as a sticky floating card.
- Currency/language visible top-right (`English EU | EGP`).

### G2A — g2a.com (desktop + mobile captured)
Product: `playstation-network-gift-card-10-usd-psn-key-united-states-i10000067097019`.
- Font: **Barlow** everywhere (6881 nodes), Roboto only in an embedded widget.
- Colors: white page, `#F5F5F5` surface, text `#0A0A0A` / `#404040`, CTA `#0868F3`, border `#D4D4D4`.
- Radii: `8px` (505 nodes) dominant, `16px` for panels, `6px` for small chips.
- H1 34px/700; price 26px/700.
- Structure: breadcrumbs → title + rating (4.9, 85 reviews, 100% recommends) → left gallery / right buy panel.
- Buy panel = **region select → amount grid (USD 10/100/50/80/1/2/3/4/5 … +59) → "Can be activated in United States" line → "How to activate" link → seller card (Gamersuniverse, 100% positive, 31039 ratings) → price 9.52 USD → full-width blue Add to cart → "View offers from 34 other sellers"**.
- Mobile: icon-only header, sticky promo bar on top, buy panel stacks below gallery.

### Loaded (formerly CDKeys) — loaded.com (desktop + mobile captured)
Product: `playstation-network-psn-card-30-usd`.
- Fonts: **Inter** body, **Poppins** for H1 (22px/800).
- Colors: page `#13122A`, card `#1B193B`, border `rgba(0,0,0,.12)`, muted `#D0CFF6`, primary button `#31AF7C`.
- Radii: `6px` (55), `3px` (52), `9999px` (20), `8px` (15) — a real 4-step scale.
- Button: 10px/16px padding, radius 3, 16px/500 — small radius, high density.
- Cards show `13% Off` chip + price `$69.99`.

### Instant Gaming — instant-gaming.com (desktop + mobile captured)
Product: `1192-buy-playstation-store-gift-card-50…`.
- Font: **Barlow** (1170 nodes).
- Colors: page `#101010`, surface `#323232`, muted `#A8A8A8`, warning `#FF3235`.
- Radii: `7px` (60), `900px` pills (26).
- Product page: big art panel left, dark buy panel right with two selects (`$50 Card`, `United States`), then price row **`$50` strikethrough · `-11%` in accent · `$44.58` at 24px+**, then heart + full-width pill CTA.
- Explicit availability bar: **"This product is NOT AVAILABLE in your country"** in a warning-tinted rounded box — a designed error state.
- Social proof line: "Last purchase of this product: 15 minutes ago".

### Kinguin — kinguin.net (desktop + mobile captured)
Product: `category/38378/playstation-network-card-usd-100-gift-card-us`.
- Fonts: **Roboto** + **Roboto Condensed** for badges/prices.
- Colors: text `#272727` / `#424242`, accent `#FB8E31` / `#FF6C00`, page white.
- Radii: `15px` (75), `2px` (26), `10px` (22), `20px` (13); discount badge has `0 0 10px` asymmetric corner.
- Buy panel: green check + **"CAN BE ACTIVATED IN: UNITED STATES"** → title → seller line ("Sold by CyberVolt, 98.72% of 183843 ratings are super!") → **`$95.68` + `-14%` badge + `$111.05` strikethrough with info icon** → "20 MORE OFFERS AVAILABLE STARTING FROM $95.68" → **PayPal blue button then orange ADD TO CART** → "YOUR TRANSACTION IS SECURE" with a lock → "KEY ACTIVATION".
- Rating block sits above the gallery (4.9, 145 reviews).

### Green Man Gaming — greenmangaming.com (desktop captured, product region-blocked)
Product page returned "GAME UNAVAILABLE WHERE YOU LIVE" — a designed full-width state with a green headline on a dark starfield, plus a "TAKE A LOOK AT OUR TOP SELLERS BEFORE YOU GO" card row. Useful as the reference for a *blocked/region* screen, not for the buy box.
- Colors: page `#161618`, accent `#00E205`, text `#E8E5E0`, alert red `#DA1106`.
- Radii `3px`/`10px`/`5px`; H1 `rawline` 48px/900.

## 2. Egyptian / Arabic commerce

### Noon Egypt (Arabic RTL) — noon.com/egypt-ar (desktop + mobile captured)
Product: `playstation-us-50-usd-gift-card/N70017413V/p/`.
- Font stack: **`NoontreeCurrency, Cairo, Tahoma, sans-serif`** — Cairo is the Arabic fallback in production at the biggest Arabic retailer.
- Colors: body text `#404553`, heading `#101628`, CTA `#0057FF`, alt surface `#F7F8FA`; brand header yellow (screenshot).
- Radii: `12px` (18), `16px` (11), `999px` (6), `10px` (3).
- H1 is only **16px/500** — Arabic commerce keeps the product title small and puts weight on price and CTA instead.
- Mobile (RTL): yellow header row with location + menu, search row with wishlist heart at the inline-start, breadcrumb, full-bleed art, then a **sticky bottom bar with quantity stepper + "Add to cart"** and a **5-item bottom tab bar** (Home / Categories / Save more / Account / Cart) with the home item on the right.
- No text-overflow on Arabic titles; the whole page is mirrored including icon order.

### Amazon.eg — attempted, not captured
Navigation returned Apple's page (session/navigation anomaly on the second browser lease). No Amazon.eg measurements are claimed anywhere in this skill.

### Jumia Egypt — jumia.com.eg (not captured)
Cloudflare "Verifying you are human" loop on both configs. The only render captured was the CSS-less DOM: real prices (`EGP 819.00`, `EGP 879.00`, `-7%`) with no layout. Kept only as the reminder in `analysis.md` that structure must survive without CSS.

### B.TECH — btech.com (not captured)
Product URL from search returned "Page Not Found" (site reorganized). Not captured.

## 3. Gamivo — (not captured)
Cloudflare interstitial on config-b and config-h. Not captured, no values claimed.

## 4. Design-system sources (numbers copied from the packages themselves)

| Source | Values used | Exact location |
|---|---|---|
| Apple HIG | iOS type scale 34/41, 28/34, 22/28, 20/25, 17/22 (headline semibold), 16/21, 15/20, 13/18, 12/16, 11/13; default body 17pt, min 11pt | `developer.apple.com/design/human-interface-guidelines/typography` (rendered tables read from the live page) |
| Material 3 | type scale (display-l 3.5625/4 … label-l .875/1.25), shape xs4/sm8/md12/lg16/xl28/full9999, elevation 0/1/3/6/8/12 | `github.com/material-components/material-web` → `tokens/versions/v0_192/md-sys-typescale.scss`, `md-sys-shape.scss`, `md-sys-elevation.scss` |
| Shopify Polaris | space 0/1/2/4/6/8/12/16/20/24/32/40/48/64/80/96/112/128; font sizes 11–40; weights 450/550/650/700; radii 0–30 + full; shadows 100–600; breakpoints 0/490/768/1040/1440 | `@shopify/polaris-tokens@9.4.2` → `dist/cjs/src/themes/base/{space,font,shadow,border,text,height,breakpoints}.js` |
| IBM Carbon | spacing 2/4/8/12/16/24/32/40/48/64/80/96/160; type scale 12–112; radii 0/2/4/8/16/24/max | `@carbon/layout@11.65.0` → `lib/index.js`; `@carbon/type@11.73.0` → `lib/scale.d.ts` |
| Atlassian | space 0/2/4/6/8/12/16/20/24/32/40/48/64/80; radius xsmall .125rem → xxlarge 1rem | `@atlaskit/tokens@20.17.0` → `dist/` (`--ds-space-*`, `--ds-radius-*`) |
| Stripe | appearance variables: `colorPrimary #0570de`, `colorBackground #ffffff`, `colorText #30313d`, `colorDanger #df1b41`, `fontFamily "Ideal Sans, system-ui"`, `spacingUnit 2px`, `borderRadius 4px`; input variants spaced/condensed; label positions auto/above/floating | `docs.stripe.com/elements/appearance-api` |

## 5. Open items (not done, stated plainly)

1. **Cart and checkout pages** were not captured. Reaching them requires adding an item to a live cart on each store; that is a state change on someone else's site and was not worth doing without a reason. The cart/checkout specs in `GUIDE.md` §7.3 come from the buy-box patterns measured above plus the design-system form tokens, not from a captured cart screen. If exact cart/checkout evidence is wanted, the cheap route is one store (Eneba or G2A), add one item, screenshot cart + checkout, then empty it.
2. **Amazon.eg, Jumia, B.TECH, Gamivo** are missing from the evidence set (blocked or broken URLs). Arabic-market evidence rests on Noon, which is the strongest Arabic reference anyway.
3. **Linear, Airbnb, Shopify Polaris site, Atlassian site** were not screenshotted (time); their token values were taken from the published packages instead, which is the stronger source for numbers.
