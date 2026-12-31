<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_policies', function (Blueprint $table) {
            $table->id();

            // platform = admin hard caps for everyone; trader = personal stricter override.
            $table->string('scope', 16)->default('platform');
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();

            $table->unsignedInteger('max_positions_per_symbol')->nullable();
            $table->unsignedInteger('max_positions_per_account')->nullable();
            $table->unsignedInteger('max_pending_orders_per_symbol')->nullable();
            $table->unsignedInteger('max_pending_orders_per_account')->nullable();
            $table->decimal('max_lot_per_order', 18, 8)->nullable();
            $table->decimal('max_risk_per_trade_pct', 6, 3)->nullable();
            $table->decimal('max_margin_usage_pct', 6, 3)->nullable();
            $table->boolean('require_stop_loss')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['scope', 'user_id']);
        });

        Schema::create('risk_policy_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_policy_id')->nullable()->constrained('risk_policies')->nullOnDelete();
            $table->string('scope', 16);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 16)->default('updated');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_policy_audits');
        Schema::dropIfExists('risk_policies');
    }
};
