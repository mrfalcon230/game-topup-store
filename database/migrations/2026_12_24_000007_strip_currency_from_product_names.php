<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The catalogue used to write the price into the product name
 * ("PlayStation 5500 ج.م"), while every screen already renders the price from
 * price_minor. On a product page that put the currency in the heading and
 * again in the price line right under it.
 *
 * The name keeps the amount, which is what tells two cards of one brand apart;
 * the currency belongs to the price line only.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')
            ->select('id', 'name')
            ->where('name', 'like', '% ج.م')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $clean = preg_replace('/\s+ج\.م\s*$/u', '', (string) $row->name);

                    if ($clean !== null && $clean !== '' && $clean !== $row->name) {
                        DB::table('products')->where('id', $row->id)->update(['name' => $clean]);
                    }
                }
            });

        $this->stripFromOrderLines();
    }

    /**
     * Order lines keep the name they were bought under, so the same suffix is
     * sitting in that snapshot too and renders as a stray currency next to the
     * line price. Clean it the same way.
     */
    private function stripFromOrderLines(): void
    {
        DB::table('order_items')
            ->select('id', 'product_name')
            ->where('product_name', 'like', '% ج.م')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $clean = preg_replace('/\s+ج\.م\s*$/u', '', (string) $row->product_name);

                    if ($clean !== null && $clean !== '' && $clean !== $row->product_name) {
                        DB::table('order_items')->where('id', $row->id)->update(['product_name' => $clean]);
                    }
                }
            });
    }

    /**
     * Not reversible on purpose: the suffix was decoration, and the amount it
     * repeated is still stored in price_minor.
     */
    public function down(): void
    {
    }
};
