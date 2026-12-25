# The proposed direction for the Top Up store

One direction, built on what was measured in `evidence.md`, not on taste. If the owner approves it, this is what gets built.

## 1. The idea in one line

**A quiet black store, one clear price, and one orange discount badge.** Everything else (banners, graphics, game brand colors) competes with the price — and the price is what sells.

The reason comes from the evidence: stores that look expensive (Loaded, Instant Gaming, G2A, Stripe) use two saturated colors sparingly on a page. Stores that look like a marketplace (Eneba) use purple + mint + yellow + red + green on the same screen — it looks lively, but it also looks cheap, and it does not work for one focused store.

## 2. Color palette

| Role | Value | Why |
|---|---|---|
| Page background | `#0A0C12` | black with a blue cast, like Loaded `#13122A` but darker |
| Section surface | `#12151F` | separates sections without lines |
| Card | `#171B28` | one step up only, not a gradient |
| Borders | `#232838` | depth here comes from borders, not shadows |
| Primary text | `#F5F7FA` | white, not pure |
| Secondary text | `#A7B0C0` | for region and meta |
| Faint text | `#6C7689` | the struck-through price |
| CTA | `#2B5CFF` | blue — the highest trust signal on a checkout screen |
| Discount badge / counter | `#FF6A2B` | orange reads as "offer" in every store studied (Kinguin `#FB8E31`, IG orange) |
| Instant / in stock | `#12B76A` | green for state only, not for discount |
| Region warning | `#F5A524` | for the "this code will not work in Egypt" line |
| Error | `#E5484D` | for failure |

Why not purple like Eneba, or orange like Instant Gaming: both are mentally reserved by competitors, and any new Egyptian store reads as a copy. Blue on black is the only empty space left that still looks expensive and safe at the same time.

## 3. Typography

- **Arabic:** IBM Plex Sans Arabic (400/500/600/700). Fallback: Cairo, then Tahoma — Cairo already ships in Noon's production, so it is a proven safety net.
- **Latin and numerals:** Inter.
- **Price numerals:** Latin, tabular, with the currency code (`1,250 EGP` or `1,250 EGP` in Arabic).
- Weights: Arabic headings at 600, not 700 (Arabic type looks heavier than Latin at the same weight); body at 400, 16px minimum, line-height 1.75.
- A scale of 8 steps only: 32/38 · 24/30 · 20/26 · 24/28 (price) · 18/22 (card price) · 16/24 · 14/20 · 13/18.

## 4. Home page structure (mobile first)

1. **56px header** — menu, logo, search (an icon that opens a sheet, not an input), cart with a counter. Under it a thin line: `Arabic · EGP` + currency switch.
2. **Platform strip** — horizontal scroll, 72px tiles: PlayStation · Xbox · Steam · Google Play · Apple · Nintendo · gift cards. This is the most important element on the page, because it moves the visitor to their place in a second.
3. **"Today's deals"** — 2 cards per row, an orange `-25%` badge, and a small counter inside the first card only.
4. **Category shelves** — "PlayStation cards" with 6 cards + "see all", then Xbox, then Steam. A shelf is 6 cards on desktop, 2×3 on mobile.
5. **Trust strip** — 3 items only: instant delivery · secure payment (InstaPay/Vodafone Cash/Visa) · WhatsApp support.
6. **Small-denomination categories** — 500 / 1000 / 2000 chips for the top 3 brands, because most purchases in Egypt start from "how much do I have".
7. **Footer** — an accordion on mobile, payment logos, one line about refunds.

What we do not do: a carousel filling the first screen (like Eneba) — the first screen has to hold the search and the first row of cards.

## 5. Product page

A fixed order (exactly the order Kinguin and G2A use, because that is what the user has learned):

```
breadcrumbs
square art (neutral background, no tint)
product name H1 24/700
chips: platform + region (flag + US/EG)
one fact line: digital code · instant delivery · valid in Egypt
price block: [struck] [price 24/700] [-25%]
primary CTA, full width, 52px
how to use (3 steps)
accordion: details / refunds / questions
similar cards
sticky bottom bar (mobile) once the CTA scrolls away
```

The price takes `prices[]` from the backend as it is: `formatted` for display, `compare_at_price_formatted` for the struck price (shown only when larger), and `discount_percent` for the badge — with no arithmetic in the view.

## 6. What separates this from the rejected design

- One color for the action, one for the offer. Not three.
- Every card says: what this is, which region, how much, and whether it is instant.
- Region sits above the price, not in a hidden tab.
- Mobile is not a shrunken copy: a sticky buy bar, an icon header, a 2× grid.
- No banner competing with the products on the first screen.
- Every number comes from the backend, and the view computes no discount.

## 7. What still needs the owner's decision

1. The dark direction (proposed) or light like G2A? Dark is closer to the gaming identity and cheaper to make impressive; light is clearer to read in sunlight and under strong lighting.
2. Blue `#2B5CFF` as the CTA — or green/orange so it looks different from G2A?
3. Is Arabic the default or English? (Proposal: Arabic default, English switch in the header.)
