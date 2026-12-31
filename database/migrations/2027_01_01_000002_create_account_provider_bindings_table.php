<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_provider_bindings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('trading_account_id')
                ->unique()
                ->constrained('trading_accounts')
                ->cascadeOnDelete();

            // simulated | mt5_bridge (internal only — never sent to trader-facing payloads)
            $table->string('provider', 24)->default('simulated');

            // External provider account reference (e.g. MT5 login) — filled by the bridge later.
            $table->string('provider_account_ref', 64)->nullable();

            $table->json('provider_meta')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_provider_bindings');
    }
};
