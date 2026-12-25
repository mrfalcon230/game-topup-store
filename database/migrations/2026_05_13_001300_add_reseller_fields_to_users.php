<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // active | suspended. Null means the account is not a reseller.
            $table->string('reseller_status', 20)->nullable()->after('role');
            $table->unsignedBigInteger('credit_limit_minor')->default(0)->after('reseller_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['reseller_status', 'credit_limit_minor']);
        });
    }
};
