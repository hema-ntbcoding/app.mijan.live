<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('trading_account_id')->constrained('trading_accounts')->cascadeOnDelete();
            $table->foreignId('symbol_id')->constrained('symbols')->cascadeOnDelete();

            // buy | sell
            $table->string('side', 8);

            // market | limit | stop_limit (limit / stop_limit arrive in Slice 3)
            $table->string('type', 16)->default('market');

            // pending | triggered | filled | cancelled | expired
            $table->string('status', 16)->default('pending');

            $table->decimal('qty', 18, 8);
            $table->decimal('price', 18, 8)->nullable();
            $table->decimal('stop_price', 18, 8)->nullable();
            $table->decimal('sl_price', 18, 8)->nullable();
            $table->decimal('tp_price', 18, 8)->nullable();

            $table->decimal('filled_qty', 18, 8)->default(0);
            $table->decimal('filled_price', 18, 8)->nullable();

            // Idempotency key sent by the deck — duplicate taps never create duplicate orders.
            $table->string('client_order_id', 64)->nullable();

            $table->timestamp('filled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->unique(['trading_account_id', 'client_order_id']);
            $table->index(['trading_account_id', 'status']);
            $table->index(['symbol_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_orders');
    }
};
