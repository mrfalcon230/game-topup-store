<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Second pass over the currency suffix in product names.
 *
 * The first migration (2026_12_24_000007) only matched names ending in
 * " ج.م" with a space before it, and only when nothing followed the suffix, so
 * two shapes survived it:
 *
 *   "Xbox 250 ج.م   "  - trailing whitespace after the suffix
 *   "Xbox 250ج.م"      - no space between the amount and the suffix
 *
 * Both still render the currency twice on a card, next to the price line.
 * This pass is deliberately broader in what it selects and still narrow in what
 * it changes: the suffix is only removed when it is the last thing in the name,
 * so a name that continues after the suffix, or a longer word that merely starts
 * with the same letters, is left untouched.
 *
 * order_items.product_name is not touched on purpose. That column is the
 * receipt: it records the name the customer bought under, and rewriting
 * history to fix a display bug is the wrong trade.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')
            ->select('id', 'name')
            ->where('name', 'like', '%ج.م%')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $name = (string) $row->name;

                    // The suffix, with or without a space in front of it, at the
                    // very end of the name (trailing whitespace allowed).
                    $clean = preg_replace('/\s*ج\.م\s*$/u', '', $name);
                    $clean = $clean === null ? null : trim($clean);

                    if ($clean !== null && $clean !== '' && $clean !== $name) {
                        DB::table('products')->where('id', $row->id)->update(['name' => $clean]);
                    }
                }
            });
    }

    /**
     * Not reversible: the suffix repeated an amount that is still stored in
     * price_minor, so nothing is lost by dropping it.
     */
    public function down(): void {}
};
