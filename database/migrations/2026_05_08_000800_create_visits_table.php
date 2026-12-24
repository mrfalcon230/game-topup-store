<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            // One row per visitor session per day, so the conversion rate is
            // visitors who bought, not page views.
            $table->string('session_id', 100);
            $table->string('source', 40)->default('direct');
            $table->string('referrer', 255)->nullable();
            $table->string('landing_path', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['session_id', 'created_at']);
            $table->index('source');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
