<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_positions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('trading_account_id')->constrained('trading_accounts')->cascadeOnDelete();
            $table->foreignId('symbol_id')->constrained('symbols')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('paper_orders')->nullOnDelete();

            // buy = long, sell = short
            $table->string('side', 8);

            $table->decimal('qty', 18, 8);
            $table->decimal('entry_price', 18, 8);
            $table->decimal('sl_price', 18, 8)->nullable();
            $table->decimal('tp_price', 18, 8)->nullable();

            $table->decimal('margin_used', 18, 2)->default(0);

            // open | closed
            $table->string('status', 16)->default('open');

            $table->decimal('close_price', 18, 8)->nullable();
            $table->decimal('realized_pnl', 18, 2)->default(0);

            // manual | close_all | sl_hit | tp_hit | stop_out
            $table->string('close_reason', 24)->nullable();

            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['trading_account_id', 'status']);
            $table->index(['trading_account_id', 'symbol_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_positions');
    }
};
