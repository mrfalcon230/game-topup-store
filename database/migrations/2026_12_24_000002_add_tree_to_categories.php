<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The category tree the storefront's navigation is built from.
 *
 * Two levels only: a root, and its children. parent_id stays null on a root,
 * and a child's parent must itself be a root, which the controller enforces
 * because SQLite cannot express that as a constraint here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('categories')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->after('position');
            $table->boolean('visible')->default(true)->after('sort_order');
            $table->string('icon')->nullable()->after('visible');
            $table->string('image_path')->nullable()->after('icon');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['sort_order', 'visible', 'icon', 'image_path']);
        });
    }
};
