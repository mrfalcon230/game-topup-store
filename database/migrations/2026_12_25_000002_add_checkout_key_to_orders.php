<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A double-submitted checkout form used to create two orders and, with the
 * wallet ticked, charge the balance twice. The API already had an
 * Idempotency-Key header; the web form had nothing. This column carries the
 * token the form was rendered with, so the second submit finds the first order
 * and lands on it instead of creating another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('checkout_key', 64)->nullable()->after('reference');
            $table->unique(['user_id', 'checkout_key']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'checkout_key']);
            $table->dropColumn('checkout_key');
        });
    }
};
