<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A product was called «Apple 25», which says the amount and nothing else. A
 * shopper reading a grid of them cannot tell what is being sold. The name now
 * says it: «بطاقة Apple 25 دولار».
 *
 * This runs over the rows that already exist, so a shop that is already
 * installed gets the same names as a fresh one. A name that already says
 * «بطاقة» is left alone, so running it twice changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')
            ->select('id', 'name')
            ->orderBy('id')
            ->chunk(200, function ($products) {
                foreach ($products as $product) {
                    $name = trim((string) $product->name);

                    if ($name === '' || str_starts_with($name, 'بطاقة')) {
                        continue;
                    }

                    if (! preg_match('/^(.+?)\s+(\d+(?:\.\d+)?)$/u', $name, $matches)) {
                        continue;
                    }

                    DB::table('products')->where('id', $product->id)->update([
                        'name' => 'بطاقة '.trim($matches[1]).' '.$matches[2].' دولار',
                    ]);
                }
            });
    }

    public function down(): void
    {
        // The old name is not recoverable from the new one, and a shop that
        // rolls back keeps names that say more than they used to.
    }
};
