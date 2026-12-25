<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second way to sell: some platforms are topped up by the buyer's player ID,
 * not by an email and password or a code (PUBG, Free Fire, CoD Mobile, Fortnite).
 *
 * The ID belongs to the *line*, not the order: one cart can top up two accounts.
 * Nothing is reserved from stock for these products — there is no code to hold —
 * and the order waits for the seller to top the account up by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('fulfillment_type', 20)->default('credentials')->after('is_active');
            $table->unsignedSmallInteger('player_id_min')->nullable()->after('fulfillment_type');
            $table->unsignedSmallInteger('player_id_max')->nullable()->after('player_id_min');
            $table->string('player_id_label', 40)->default('ID اللاعب')->after('player_id_max');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('player_id', 32)->nullable()->after('quantity');
            $table->string('player_nickname', 80)->nullable()->after('player_id');
            $table->boolean('player_id_verified')->default(false)->after('player_nickname');
            $table->timestamp('verified_at')->nullable()->after('player_id_verified');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['player_id', 'player_nickname', 'player_id_verified', 'verified_at']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['fulfillment_type', 'player_id_min', 'player_id_max', 'player_id_label']);
        });
    }
};
