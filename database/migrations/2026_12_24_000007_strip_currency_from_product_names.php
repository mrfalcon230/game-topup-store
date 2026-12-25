<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The catalogue used to write the price into the product name
 * (the product name carried the price), while every screen already renders it from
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
            ->where('name', 'like', '%ج.م%')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $clean = preg_replace('/\s+ج\.م\s*$/u', '', (string) $row->name);

                    if ($clean !== null && $clean !== '' && $clean !== $row->name) {
                        DB::table('products')->where('id', $row->id)->update(['name' => $clean]);
                    }
                }
            });

    }

    /**
     * Not reversible on purpose: the suffix was decoration, and the amount it
     * repeated is still stored in price_minor.
     */
    public function down(): void {}
};
