<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's own Telegram bot: the token and the chat it talks to, plus one
 * switch per kind of message.
 *
 * The token is stored with Laravel's `encrypted` cast, so it is ciphertext at
 * rest and never leaves the panel except to the Telegram API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_settings', function (Blueprint $table): void {
            $table->id();
            $table->text('bot_token')->nullable();
            $table->text('chat_id')->nullable();
            $table->boolean('enabled')->default(false);
            // Which kinds of message go out. Empty means none.
            $table->json('types')->nullable();
            $table->string('status', 20)->default('untested');
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('notification_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 40);
            $table->string('title', 160);
            $table->boolean('ok')->default(false);
            $table->string('error', 300)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_attempts');
        Schema::dropIfExists('telegram_settings');
    }
};
