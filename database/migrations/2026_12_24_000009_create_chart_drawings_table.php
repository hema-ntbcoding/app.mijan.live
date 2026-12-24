<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_drawings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // symbol:{id} | dataset:{id}
            $table->string('instrument_key', 40);

            // trend_line | horizontal_line | vertical_line | price_range | long_position |
            // short_position | fib_retracement | rectangle | circle | brush | pin_point | text
            $table->string('tool', 32);

            // Data coordinates ([{time: unix seconds, price: float}, ...]) so drawings stay
            // accurate on every timeframe / zoom level.
            $table->json('points');

            // Presentation only: color, width, text, fontSize ...
            $table->json('settings')->nullable();

            // null = visible on all timeframes, token (15m, 1h, 7m ...) = only that timeframe
            $table->string('timeframe', 8)->nullable();

            $table->timestamps();

            $table->index(['user_id', 'instrument_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_drawings');
    }
};
