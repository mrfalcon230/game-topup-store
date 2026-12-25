<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every webhook whose amount did not equal the order total, kept so the seller
 * can see someone trying it instead of only reading a log line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_amount_mismatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_reference', 40)->nullable();
            $table->string('gateway', 40);
            $table->string('event_id', 120)->nullable();
            $table->integer('expected_minor');
            $table->integer('received_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['gateway', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_amount_mismatches');
    }
};
