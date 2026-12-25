<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The storefront filters by active products per platform and sorts by price;
 * the admin lists orders per customer and per status. These composite indexes
 * keep those reads off a full table scan as the catalog and order history grow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['is_active', 'platform', 'price_minor'], 'products_active_platform_price_idx');
            $table->index(['is_active', 'category_id'], 'products_active_category_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['status', 'created_at'], 'orders_status_created_idx');
            $table->index(['status', 'paid_at'], 'orders_status_paid_idx');
        });

        Schema::table('product_codes', function (Blueprint $table): void {
            $table->index(['product_id', 'status', 'id'], 'product_codes_product_status_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_active_platform_price_idx');
            $table->dropIndex('products_active_category_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_status_created_idx');
            $table->dropIndex('orders_status_paid_idx');
        });

        Schema::table('product_codes', function (Blueprint $table): void {
            $table->dropIndex('product_codes_product_status_id_idx');
        });
    }
};
