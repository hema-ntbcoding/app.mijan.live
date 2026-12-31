<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_accounts', function (Blueprint $table) {
            $table->id();

            // Public Mijan account number shown to the trader (e.g. MJ-482913).
            // Never encodes provider details — provider mapping lives in account_provider_bindings.
            $table->string('account_no', 16)->unique();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // Trader-facing identity: what this account is and what strategy it is for.
            $table->string('name', 60);
            $table->string('purpose', 200)->nullable();

            $table->string('currency', 8)->default('USD');
            $table->decimal('starting_balance', 18, 2);
            $table->decimal('balance', 18, 2);
            $table->decimal('equity', 18, 2);
            $table->unsignedInteger('leverage')->default(100);

            // active | archived
            $table->string('status', 16)->default('active');

            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_accounts');
    }
};
