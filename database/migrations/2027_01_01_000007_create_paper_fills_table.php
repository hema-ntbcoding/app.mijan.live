<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_fills', function (Blueprint $table) {
            $table->id();

            $table->foreignId('trading_account_id')->constrained('trading_accounts')->cascadeOnDelete();
            $table->foreignId('symbol_id')->constrained('symbols')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('paper_orders')->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('paper_positions')->nullOnDelete();

            // open | close
            $table->string('kind', 8);

            // Execution side: buy (long open / short close) | sell (short open / long close)
            $table->string('side', 8);

            $table->decimal('qty', 18, 8);
            $table->decimal('price', 18, 8);
            $table->decimal('spread', 18, 8)->nullable();
            $table->decimal('commission', 18, 2)->default(0);
            $table->decimal('realized_pnl', 18, 2)->nullable();

            // manual | close_all | sl_hit | tp_hit | stop_out (close fills only)
            $table->string('reason', 24)->nullable();

            $table->timestamp('filled_at')->nullable();
            $table->timestamps();

            $table->index(['trading_account_id', 'filled_at']);
            $table->index(['position_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_fills');
    }
};
