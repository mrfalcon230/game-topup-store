<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The store buys in Egyptian pounds and sells in nine currencies, so the rate
 * it charges with is the market rate plus a margin the owner sets — a share of
 * the rate, or a flat amount in the currency the customer sees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currency_rates', function (Blueprint $table): void {
            $table->string('margin_type')->default('none')->after('rate');
            $table->decimal('margin_value', 18, 6)->default(0)->after('margin_type');
        });
    }

    public function down(): void
    {
        Schema::table('currency_rates', function (Blueprint $table): void {
            $table->dropColumn(['margin_type', 'margin_value']);
        });
    }
};
