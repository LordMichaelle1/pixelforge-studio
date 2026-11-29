<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Available credit in nanodollars, holds already taken out. A cache of SUM(ledger_entries.amount_nano),
            // written in the same transaction as every entry. No CHECK >= 0 on purpose: holds are refused when they
            // don't fit, but a provider bill above the reserved maximum must still be recorded, not rejected.
            $table->bigInteger('balance_nano')->default(0);
            $table->boolean('is_admin')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['balance_nano', 'is_admin']);
        });
    }
};
