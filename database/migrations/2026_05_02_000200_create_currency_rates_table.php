<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currency_rates', function (Blueprint $table) {
            $table->id();
            $table->char('code', 3)->unique();
            // Units of this currency for 1 unit of the base currency.
            $table->decimal('rate', 18, 8)->default(1);
            $table->boolean('enabled')->default(true);
            $table->boolean('is_base')->default(false);
            $table->timestamp('rates_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            // The rate the customer saw at checkout, kept with the order so a
            // later refresh never rewrites what they agreed to pay.
            $table->decimal('exchange_rate', 18, 8)->default(1)->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('exchange_rate');
        });

        Schema::dropIfExists('currency_rates');
    }
};
