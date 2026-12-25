<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order list asks for one customer's orders, newest first:
 *
 *     WHERE user_id = ? ORDER BY created_at DESC
 *
 * The only index on the table was (user_id, status), so every page of every
 * customer's order list read the customer's whole history and sorted it in
 * memory — a filesort that grows with the shop, on the page people open most.
 *
 * (user_id, status) stays: the account page and the admin filters count orders
 * by status, and dropping it would trade one slow query for another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'created_at']);
        });
    }
};
