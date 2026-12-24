<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('code')->unique();
            $table->string('status')->default('available');
            // order_items is created by a later migration. SQLite accepts a
            // forward reference and checks it at run time; MySQL refuses to
            // create the constraint until the table exists, so there the
            // column is plain and the key is added by 000500.
            $table->foreignId('order_item_id')->nullable();

            if (DB::connection()->getDriverName() !== 'mysql') {
                $table->foreign('order_item_id')->references('id')->on('order_items')->nullOnDelete();
            }
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_codes');
    }
};
