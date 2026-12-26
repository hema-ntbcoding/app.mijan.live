<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_ticks', function (Blueprint $table) {
            $table->unsignedBigInteger('symbol_id');
            $table->unsignedBigInteger('time_msc');
            $table->unsignedSmallInteger('seq')->default(0);
            $table->decimal('bid', 18, 8);
            $table->decimal('ask', 18, 8);
            $table->decimal('last', 18, 8)->nullable();
            $table->unsignedBigInteger('volume')->default(0);
            $table->decimal('volume_real', 20, 8)->nullable();
            $table->unsignedSmallInteger('flags')->default(0);

            // Same-millisecond ticks are ordered with `seq`; this clustered key keeps density high.
            $table->primary(['symbol_id', 'time_msc', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_ticks');
    }
};
