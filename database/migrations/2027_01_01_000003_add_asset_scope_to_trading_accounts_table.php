<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            // USD accounts: explicit list of allowed symbol codes (e.g. ["XAUUSD", "BTCUSD"]).
            $table->json('allowed_symbols')->nullable()->after('leverage');

            // INR (Fyers) accounts: allowed market segments (["all"] or ["equity", "options", ...]).
            $table->json('allowed_markets')->nullable()->after('allowed_symbols');
        });
    }

    public function down(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->dropColumn(['allowed_symbols', 'allowed_markets']);
        });
    }
};
