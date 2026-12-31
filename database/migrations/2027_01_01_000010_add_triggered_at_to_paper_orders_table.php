<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paper_orders', function (Blueprint $table) {
            // Set when a Stop Limit order crosses its stop price and turns into a working limit order.
            $table->timestamp('triggered_at')->nullable()->after('filled_at');
        });
    }

    public function down(): void
    {
        Schema::table('paper_orders', function (Blueprint $table) {
            $table->dropColumn('triggered_at');
        });
    }
};
