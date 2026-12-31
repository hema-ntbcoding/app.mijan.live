<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instrument_specs', function (Blueprint $table) {
            $table->id();

            // Per-symbol overrides for the paper order engine. Null columns fall back to
            // config/paper.php market profiles and the symbol's own tick/contract metadata.
            $table->foreignId('symbol_id')->unique()->constrained('symbols')->cascadeOnDelete();

            $table->decimal('lot_min', 18, 8)->nullable();
            $table->decimal('lot_max', 18, 8)->nullable();
            $table->decimal('lot_step', 18, 8)->nullable();
            $table->unsignedInteger('max_positions')->nullable();
            $table->decimal('default_sl_distance', 18, 8)->nullable();
            $table->decimal('default_tp_rr', 6, 2)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instrument_specs');
    }
};
