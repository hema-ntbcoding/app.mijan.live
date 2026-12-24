<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Almost every catalog row is active; this single-column index makes MySQL choose a
        // slower index scan for search/count queries instead of a cheap table scan.
        Schema::table('symbols', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('symbols', function (Blueprint $table) {
            $table->index('is_active');
        });
    }
};
