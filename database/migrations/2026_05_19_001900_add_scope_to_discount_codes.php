<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A coupon can cover the whole store, one category or one product. Until now
 * the only narrowing was a list of excluded products, which cannot express
 * "20% off PlayStation cards".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_codes', function (Blueprint $table): void {
            $table->string('scope', 20)->default('all')->after('type');
            $table->unsignedBigInteger('scope_id')->nullable()->after('scope');
        });
    }

    public function down(): void
    {
        Schema::table('discount_codes', function (Blueprint $table): void {
            $table->dropColumn(['scope', 'scope_id']);
        });
    }
};
