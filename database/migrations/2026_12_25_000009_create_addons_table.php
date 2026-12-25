<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Installed addons and their switch.
 *
 * The row outlives a request: it says whether the addon is loaded at all, and
 * how many times it has thrown. The manifest is copied in so the panel can list
 * an addon whose folder is on a disk the web process cannot read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addons', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 120);
            $table->string('version', 32);
            $table->string('author', 120)->nullable();
            $table->text('description')->nullable();
            $table->json('manifest')->nullable();
            $table->boolean('enabled')->default(false);
            $table->unsignedTinyInteger('failures')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addons');
    }
};
