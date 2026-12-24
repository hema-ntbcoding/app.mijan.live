<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('ai_access_enabled')->default(true)->after('status');
            $table->unsignedInteger('ai_prompt_limit')->default(50)->after('ai_access_enabled');
            $table->unsignedInteger('ai_prompts_used')->default(0)->after('ai_prompt_limit');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ai_access_enabled', 'ai_prompt_limit', 'ai_prompts_used']);
        });
    }
};
