<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('base_url');
            // Encrypted with the application key.
            $table->text('api_key')->nullable();
            $table->string('adapter')->default('generic-json');
            $table->boolean('active')->default(true);
            $table->char('currency', 3)->default('EGP');
            // The path that holds the array of items, e.g. "data.items".
            $table->string('items_root')->nullable();
            // Percentage added on top of the supplier price, e.g. 12.50.
            $table->decimal('markup_percent', 6, 2)->default(0);
            $table->unsignedInteger('sync_interval_minutes')->default(60);
            $table->timestamp('last_sync_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            // external_id | name | price | stock | image | description
            $table->string('field', 30);
            // Path relative to the supplier's items_root, e.g. "price.amount".
            $table->string('source_path');
            // none | divide_100 | multiply_100 | int | string
            $table->string('transform', 20)->default('none');
            $table->boolean('required')->default(false);
            $table->timestamps();

            $table->unique(['supplier_id', 'field']);
        });

        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_id');
            $table->json('last_payload')->nullable();
            $table->boolean('missing')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'external_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            // Stock that comes from a supplier feed instead of our own codes.
            $table->unsignedInteger('supplier_stock')->nullable()->after('price_minor');
            // Set when the seller edits the price by hand; a sync must not
            // overwrite it.
            $table->boolean('manual_override')->default(false)->after('supplier_stock');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['supplier_stock', 'manual_override']);
        });

        Schema::dropIfExists('supplier_products');
        Schema::dropIfExists('supplier_mappings');
        Schema::dropIfExists('suppliers');
    }
};
