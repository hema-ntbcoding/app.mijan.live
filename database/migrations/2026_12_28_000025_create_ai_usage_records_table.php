<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignId('ai_user_message_id')->nullable()->constrained('ai_messages')->nullOnDelete();
            $table->foreignId('ai_assistant_message_id')->nullable()->unique('ai_usage_assistant_unique')->constrained('ai_messages')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 32)->default('deepseek');
            $table->string('model', 120)->nullable();
            $table->unsignedSmallInteger('call_index')->default(1);
            $table->unsignedBigInteger('prompt_tokens')->default(0);
            $table->unsignedBigInteger('completion_tokens')->default(0);
            $table->unsignedBigInteger('total_tokens')->default(0);
            $table->unsignedBigInteger('cached_tokens')->default(0);
            $table->unsignedBigInteger('cache_miss_tokens')->default(0);
            $table->unsignedBigInteger('reasoning_tokens')->default(0);
            $table->string('finish_reason', 32)->nullable();
            $table->string('currency', 8)->default('USD');
            $table->decimal('cache_hit_rate', 18, 10)->default(0);
            $table->decimal('cache_miss_rate', 18, 10)->default(0);
            $table->decimal('output_rate', 18, 10)->default(0);
            $table->decimal('cache_hit_cost', 20, 12)->default(0);
            $table->decimal('cache_miss_cost', 20, 12)->default(0);
            $table->decimal('output_cost', 20, 12)->default(0);
            $table->decimal('total_cost', 20, 12)->default(0);
            $table->boolean('usage_missing')->default(false);
            $table->json('raw_usage')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamps();

            $table->index(['ai_conversation_id', 'called_at']);
            $table->index(['ai_user_message_id']);
            $table->index(['user_id', 'called_at']);
            $table->index(['model', 'called_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_records');
    }
};
