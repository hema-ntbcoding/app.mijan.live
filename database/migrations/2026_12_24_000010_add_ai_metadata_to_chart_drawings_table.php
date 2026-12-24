<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_drawings', function (Blueprint $table) {
            $table->string('source', 16)->default('user')->after('timeframe');
            $table->string('group_id', 64)->nullable()->after('source');
            $table->string('label', 120)->nullable()->after('group_id');

            $table->index(['user_id', 'instrument_key', 'source']);
            $table->index(['user_id', 'instrument_key', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::table('chart_drawings', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'instrument_key', 'source']);
            $table->dropIndex(['user_id', 'instrument_key', 'group_id']);
            $table->dropColumn(['source', 'group_id', 'label']);
        });
    }
};
