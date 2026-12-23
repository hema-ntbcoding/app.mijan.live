<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_candles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('symbol_id')->constrained('symbols')->cascadeOnDelete();

            // Timeframe token: 1m, 5m, 1h, 1D ... (custom timeframes aggregated from base 1m)
            $table->string('timeframe', 8);

            // Candle open time, always UTC
            $table->dateTime('time', 3);

            // Bid candles (canonical OHLC)
            $table->decimal('open', 20, 8);
            $table->decimal('high', 20, 8);
            $table->decimal('low', 20, 8);
            $table->decimal('close', 20, 8);

            // Ask candles (null when the source has no ask side)
            $table->decimal('ask_open', 20, 8)->nullable();
            $table->decimal('ask_high', 20, 8)->nullable();
            $table->decimal('ask_low', 20, 8)->nullable();
            $table->decimal('ask_close', 20, 8)->nullable();

            // Spread at candle time (points as given by source + converted price value)
            $table->unsignedInteger('spread_points')->nullable();
            $table->decimal('spread_price', 20, 8)->nullable();

            // Volume: FX/CFD sources report tick volume (real volume is 0), crypto reports both
            $table->unsignedBigInteger('tick_volume')->nullable();
            $table->decimal('real_volume', 24, 8)->nullable();
            $table->unsignedInteger('trades_count')->nullable();

            // exact | derived | none
            $table->string('bid_ask_source', 10)->default('none');

            // live | backfill | incremental | import
            $table->string('origin', 12)->default('backfill');

            $table->boolean('is_final')->default(true);
            $table->json('extra')->nullable();

            $table->timestamps();

            $table->unique(['symbol_id', 'timeframe', 'time'], 'market_candles_unique');
            $table->index(['timeframe', 'time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_candles');
    }
};
