<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('symbol_id')->unique()->constrained('symbols')->cascadeOnDelete();

            // Latest bid/ask snapshot per symbol (live chart & execution read this)
            $table->decimal('bid', 20, 8);
            $table->decimal('ask', 20, 8);
            $table->decimal('spread', 20, 8)->default(0);
            $table->decimal('bid_qty', 24, 8)->nullable();
            $table->decimal('ask_qty', 24, 8)->nullable();

            $table->string('source', 32);
            $table->dateTime('quoted_at', 3);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_quotes');
    }
};
