<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            // Name and price are snapshotted so a later catalog edit cannot
            // rewrite the history of an order that has already been paid.
            $table->string('product_name');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();
        });

        // MySQL could not point product_codes at this table before it existed.
        if (DB::connection()->getDriverName() === 'mysql') {
            Schema::table('product_codes', function (Blueprint $table): void {
                $table->foreign('order_item_id')->references('id')->on('order_items')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
