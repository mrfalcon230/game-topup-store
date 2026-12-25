<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who marked a top-up as shipped, and when.
 *
 * A manual top-up is a promise made by a person. The order has to carry that
 * person's name, so a customer asking "where is my balance?" gets an answer and not a
 * shrug.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('fulfilled_by')->nullable()->after('paid_at')
                ->constrained('users')->nullOnDelete();
            // `fulfilled_at` already exists on the orders table; only the
            // person and the note are new.
            $table->string('fulfilment_note', 200)->nullable()->after('fulfilled_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fulfilled_by');
            $table->dropColumn('fulfilment_note');
        });
    }
};
