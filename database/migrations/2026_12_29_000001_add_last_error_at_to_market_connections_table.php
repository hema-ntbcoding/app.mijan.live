<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_connections', function (Blueprint $table) {
            $table->timestamp('last_error_at')->nullable()->after('last_error');
        });

        // Existing rows: the last error was written when the row was last updated.
        DB::table('market_connections')
            ->whereNotNull('last_error')
            ->whereNull('last_error_at')
            ->update(['last_error_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('market_connections', function (Blueprint $table) {
            $table->dropColumn('last_error_at');
        });
    }
};
