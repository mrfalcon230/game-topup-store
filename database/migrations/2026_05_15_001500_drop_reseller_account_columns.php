<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * There is one kind of account. A customer with a wallet and an API key is a
 * reseller; nothing about the account itself changes, so the extra columns go.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['reseller_status', 'credit_limit_minor']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('reseller_status', 20)->nullable();
            $table->unsignedBigInteger('credit_limit_minor')->default(0);
        });
    }
};
