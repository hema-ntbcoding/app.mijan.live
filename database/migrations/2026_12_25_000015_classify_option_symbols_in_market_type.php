<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Fyers option tickers end with CE/PE; earlier syncs stored every derivative as futures/commodity/currency.
        DB::table('symbols')
            ->whereIn('market_type', ['futures', 'commodity', 'currency'])
            ->where(function ($query) {
                $query->where('code', 'like', '%CE')->orWhere('code', 'like', '%PE');
            })
            ->update(['market_type' => 'options', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Original broad classification is intentionally not restored — it cannot be inferred safely.
    }
};
