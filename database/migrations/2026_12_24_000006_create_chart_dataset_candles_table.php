<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_dataset_candles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chart_dataset_id')->constrained('chart_datasets')->cascadeOnDelete();

            $table->dateTime('time', 3);

            // Bid candles
            $table->decimal('open', 20, 8);
            $table->decimal('high', 20, 8);
            $table->decimal('low', 20, 8);
            $table->decimal('close', 20, 8);

            // Ask candles
            $table->decimal('ask_open', 20, 8)->nullable();
            $table->decimal('ask_high', 20, 8)->nullable();
            $table->decimal('ask_low', 20, 8)->nullable();
            $table->decimal('ask_close', 20, 8)->nullable();

            $table->unsignedInteger('spread_points')->nullable();
            $table->decimal('spread_price', 20, 8)->nullable();

            $table->unsignedBigInteger('tick_volume')->nullable();
            $table->decimal('real_volume', 24, 8)->nullable();
            $table->unsignedInteger('trades_count')->nullable();

            // exact | derived | none
            $table->string('bid_ask_source', 10)->default('derived');

            $table->boolean('is_final')->default(true);
            $table->json('extra')->nullable();

            $table->timestamps();

            $table->unique(['chart_dataset_id', 'time'], 'dataset_candles_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_dataset_candles');
    }
};
