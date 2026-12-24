<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The second line of defence against charging one order twice.
 *
 * The service asks "was this order already charged?" after taking the wallet
 * lock, which is the real guard. This index makes the database refuse a second
 * purchase row for the same order even if that guard is ever removed or a new
 * path is added. Deposits and withdrawals carry a null order_id, and nulls do
 * not collide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->unique(['wallet_id', 'order_id', 'type'], 'wallet_transactions_order_type_unique');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropUnique('wallet_transactions_order_type_unique');
        });
    }
};
