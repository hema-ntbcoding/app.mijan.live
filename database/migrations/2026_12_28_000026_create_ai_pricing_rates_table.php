<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_pricing_rates', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50)->default('deepseek');
            $table->string('model', 100);
            $table->string('tier', 20);
            $table->decimal('input_cache_hit_rate', 18, 10)->default(0);
            $table->decimal('input_cache_miss_rate', 18, 10)->default(0);
            $table->decimal('output_rate', 18, 10)->default(0);
            $table->timestamps();

            $table->unique(['provider', 'model', 'tier'], 'ai_pricing_rates_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_pricing_rates');
    }
};
