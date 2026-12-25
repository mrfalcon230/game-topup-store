<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // The "was" price, in the product's own currency. Null means there
            // is no discount to show, and nothing is invented for it.
            $table->unsignedBigInteger('compare_at_price_minor')->nullable()->after('price_minor');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('compare_at_price_minor');
        });
    }
};
