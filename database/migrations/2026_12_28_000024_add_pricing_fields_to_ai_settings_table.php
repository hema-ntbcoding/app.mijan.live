<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->string('currency', 8)->default('USD')->after('is_enabled');
            $table->decimal('input_cache_hit_rate', 18, 10)->default(0)->after('currency');
            $table->decimal('input_cache_miss_rate', 18, 10)->default(0)->after('input_cache_hit_rate');
            $table->decimal('output_rate', 18, 10)->default(0)->after('input_cache_miss_rate');
            $table->timestamp('pricing_updated_at')->nullable()->after('output_rate');
        });
    }

    public function down(): void
    {
        Schema::table('ai_settings', function (Blueprint $table) {
            $table->dropColumn(['currency', 'input_cache_hit_rate', 'input_cache_miss_rate', 'output_rate', 'pricing_updated_at']);
        });
    }
};
