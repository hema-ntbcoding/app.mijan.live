<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_second_candles', function (Blueprint $table) {
            $table->unsignedBigInteger('symbol_id');
            $table->unsignedSmallInteger('interval_seconds');
            $table->dateTime('time', 3);
            $table->decimal('open', 18, 8);
            $table->decimal('high', 18, 8);
            $table->decimal('low', 18, 8);
            $table->decimal('close', 18, 8);
            $table->decimal('spread_open', 12, 4)->nullable();
            $table->decimal('spread_high', 12, 4)->nullable();
            $table->decimal('spread_low', 12, 4)->nullable();
            $table->decimal('spread_close', 12, 4)->nullable();
            $table->decimal('spread_avg', 12, 4)->nullable();
            $table->unsignedInteger('tick_volume')->default(0);
            $table->decimal('real_volume', 20, 8)->nullable();
            $table->boolean('is_final')->default(true);
            $table->string('origin', 12)->default('ticks');
            $table->timestamps();

            $table->primary(['symbol_id', 'interval_seconds', 'time'], 'market_second_candles_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_second_candles');
    }
};
