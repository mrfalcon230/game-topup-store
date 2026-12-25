# Code suppliers

A code supplier sells you the codes the shop delivers. The shop stores codes in
`product_codes` and hands one over per order line, inside the order's
transaction, so two shoppers cannot be given the same code.

## What it needs

Nothing for the demo: `php artisan migrate --seed` creates codes for every
product so checkout works end to end.

For a real supplier, add a driver that imports codes into `product_codes`
through the admin screen (`/admin/codes`) or a scheduled import command. The
delivery path does not change: it always claims a row from the table.

## Adding one

1. Write an importer that upserts codes with `status = available`.
2. Run it on a schedule, or on demand from the admin panel.
3. Keep the supplier's own order reference on the import so a refund can be
   traced back.

Never deliver straight from the supplier's API inside the checkout request: a
supplier timeout would then be a failed purchase.
