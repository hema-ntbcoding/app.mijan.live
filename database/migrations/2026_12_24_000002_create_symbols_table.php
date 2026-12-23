<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('symbols', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained('data_sources')->cascadeOnDelete();

            // e.g. XAUUSD (Exness), BTCUSDT (Binance)
            $table->string('code', 32);
            $table->string('name', 100);
            $table->string('market_type', 16)->default('forex');

            // Price precision & contract metadata
            $table->unsignedTinyInteger('digits')->default(2);
            $table->decimal('point', 20, 10)->default(0.01);
            $table->decimal('tick_size', 20, 10)->nullable();
            $table->decimal('contract_size', 20, 8)->default(1);

            $table->string('base_currency', 10)->nullable();
            $table->string('quote_currency', 10)->nullable();

            // e.g. {"timezone":"Europe/Athens","days":[1,2,3,4,5]}
            $table->json('trading_sessions')->nullable();

            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();

            $table->unique(['data_source_id', 'code']);
            $table->index(['market_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('symbols');
    }
};
