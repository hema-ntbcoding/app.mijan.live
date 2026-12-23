<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_sources', function (Blueprint $table) {
            $table->id();

            // Machine code: exness, binance, custom
            $table->string('code', 32)->unique();
            $table->string('name', 80);
            $table->string('type', 16)->default('broker')->index();
            $table->string('description')->nullable();

            $table->boolean('is_active')->default(true)->index();

            // Source level settings (e.g. server timezone, account type)
            $table->json('config')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_sources');
    }
};
