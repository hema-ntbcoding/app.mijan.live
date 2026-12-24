<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('symbols', function (Blueprint $table) {
            $table->string('provider_symbol', 80)->nullable()->after('code');
            $table->index(['data_source_id', 'provider_symbol']);
        });
    }

    public function down(): void
    {
        Schema::table('symbols', function (Blueprint $table) {
            $table->dropIndex(['data_source_id', 'provider_symbol']);
            $table->dropColumn('provider_symbol');
        });
    }
};
