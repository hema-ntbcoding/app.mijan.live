<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_ledger_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('trading_account_id')->constrained('trading_accounts')->cascadeOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('paper_positions')->nullOnDelete();

            // realized_pnl | commission | swap | adjustment
            $table->string('type', 24);

            // Signed amount in account currency.
            $table->decimal('amount', 18, 2);
            $table->decimal('balance_after', 18, 2);
            $table->string('description', 190)->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['trading_account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_ledger_entries');
    }
};
