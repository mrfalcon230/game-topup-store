<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_codes', function (Blueprint $table): void {
            // A code is held for an order from the moment the order is created
            // until it is paid and delivered (or the order is cancelled), so two
            // shoppers can never be sold the same code.
            $table->timestamp('reserved_at')->nullable()->after('sold_at');
        });
    }

    public function down(): void
    {
        Schema::table('product_codes', function (Blueprint $table): void {
            $table->dropColumn('reserved_at');
        });
    }
};
