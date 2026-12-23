<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('symbol_id')->nullable()->constrained('symbols')->cascadeOnDelete();
            $table->string('timeframe', 8);

            // backfill | incremental | live
            $table->string('type', 12)->default('backfill');

            $table->dateTime('range_from', 3)->nullable();
            $table->dateTime('range_to', 3)->nullable();

            // Resume point: last candle time that was fully processed
            $table->dateTime('next_cursor', 3)->nullable();

            // pending | running | completed | failed
            $table->string('status', 12)->default('pending')->index();

            $table->unsignedBigInteger('rows_imported')->default(0);
            $table->unsignedInteger('chunks_done')->default(0);
            $table->text('last_error')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            $table->timestamps();

            $table->index(['symbol_id', 'timeframe', 'type', 'status'], 'data_sync_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_sync_runs');
    }
};
