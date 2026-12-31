<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('trading_account_id')->constrained('trading_accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('symbol_id')->nullable()->constrained('symbols')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('paper_orders')->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('paper_positions')->nullOnDelete();

            // order.rejected | order.filled | position.opened | position.protection_updated |
            // position.closed | account.stop_out
            $table->string('event_type', 48);
            $table->json('payload')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['trading_account_id', 'created_at']);
            $table->index(['event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_events');
    }
};
