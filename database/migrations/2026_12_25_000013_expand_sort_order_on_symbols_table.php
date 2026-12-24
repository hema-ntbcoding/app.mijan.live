<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('symbols', function (Blueprint $table) {
            // Large Fyers masters (NSE_FO) exceed the unsigned smallint range.
            $table->unsignedInteger('sort_order')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('symbols', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0)->change();
        });
    }
};
