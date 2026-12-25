# What separates a template store from a professional one

Notes taken from the pages measured in `evidence.md` — every point carries evidence from a real site.

## 1. A card says four things, not one
- **Template:** image + name + price.
- **Professional:** image + discount badge + name + platform/region + price + struck-through price + delivery state.
- Evidence: a Kinguin card is `-14%` + `$95.68` + `$111.05` struck + an info icon. A Loaded card is `13% Off` + `$69.99`. An Instant Gaming card is `-32%` + `$40.52`. An Eneba card with no struck price on the home page reads as a catalogue, not an offer.

## 2. The discount is computed in the backend, not the view
- Template: writes `-20%` by eye.
- Professional: the badge is the real discount for the currency the user is looking at, and the struck price appears only when it really is higher.
- Why it matters here specifically: Top Up carries `prices[]` per currency, and if the badge were computed from the dollar price against the pound column, the number would look right and the money would come out wrong.

## 3. Region before price
- G2A: "Can be activated in United States" above the buy button.
- Kinguin: "CAN BE ACTIVATED IN: UNITED STATES" at the top of the buy block.
- Instant Gaming: "This product is NOT AVAILABLE in your country" in a designed warning box.
- Template: leaves it in a description below, or does not say it. The result: a support ticket, a refund, and reputation.

## 4. One primary button per screen
- Professional: G2A one blue. Kinguin blue PayPal + one orange. Noon one blue in a bottom bar.
- Template: four buttons at the same weight (buy, add to wishlist, share, compare) — the eye does not know where to go.
- Eneba is the busy exception (purple + mint + yellow + red), and it is the exception of a large marketplace, not a single store.

## 5. A system, not a pile of values
- Radius counts measured: G2A 4 values (6/8/16), Loaded 4 (3/6/8/9999), Kinguin 4 (2/10/15/20), Noon 4 (10/12/16/999).
- Template: every component with its own corner radius, so the page looks assembled.
- Same story with type: Eneba one family (Metropolis), Loaded two (Inter + Poppins for headings), G2A one (Barlow). The template leaves three or four.

## 6. Trust is written, not imagined
- Kinguin: "YOUR TRANSACTION IS SECURE" + a lock, and "98.72% of 183843 ratings".
- G2A: the seller card with 100% positive and 31039 ratings.
- Instant Gaming: "Last purchase of this product: 15 minutes ago".
- Template: "100% safe" with no number and no name.

## 7. Mobile is completed, not shrunk
- Noon: a sticky bottom bar with quantity + "add to cart", a five-item tab bar, and page elements mirrored correctly in RTL.
- G2A/Kinguin: an icon-only header, and the buy block drops below the images.
- Eneba: the whole first mobile screen is a banner — the catalogue is below the fold. That is what we reject.
- Template: the same desktop, shrunk; 30px buttons; no buy bar.

## 8. Designed empty and blocked states
- Instant Gaming builds a "not available in your country" box.
- Green Man Gaming builds a full screen "GAME UNAVAILABLE WHERE YOU LIVE" with alternatives.
- Template: it breaks or stays empty. (See the Jumia note: when the CSS failed, the page became numbers and lines — the structure has to hold up without styling.)

## 9. Copy answers the objection, it does not describe
- "KEY ACTIVATION", "How to activate: Check activation guide", "Digital download", "Instant delivery".
- Template: "buy now", and nothing else.

## 10. Vertical rhythm is deliberate
- Measured spacing: a 4px base, card padding 12–16, grid gap 8–12 on mobile, section rhythm 32 mobile / 48–64 desktop.
- Template: random 13, 22 and 37 — the difference is not seen by the user's eye, but it is felt as "not quite right".

---

**The summary in one line:** a template arranges elements; a professional store arranges **decisions**. Every element on the screen answers one objection (too expensive? not for my country? when does it arrive?), and every number in it comes from data, not from guessing.
