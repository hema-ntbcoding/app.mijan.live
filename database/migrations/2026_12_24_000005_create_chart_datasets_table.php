<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_datasets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('name', 100);
            $table->string('symbol_label', 32)->default('SYNTH');
            $table->string('market_type', 16)->default('synthetic');

            // Generated at base timeframe, higher/custom timeframes aggregated on the fly
            $table->string('base_timeframe', 8)->default('1m');

            $table->dateTime('start_at', 3)->nullable();
            $table->dateTime('end_at', 3)->nullable();
            $table->unsignedInteger('candle_count')->default(0);

            // random_walk | preset_trend_up | preset_crash | ...
            $table->string('generator_type', 32)->default('random_walk');
            $table->json('generator_params')->nullable();
            $table->bigInteger('seed')->nullable();

            // private | public
            $table->string('visibility', 12)->default('private')->index();

            // pending | generating | ready | failed
            $table->string('status', 12)->default('pending')->index();

            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_datasets');
    }
};
