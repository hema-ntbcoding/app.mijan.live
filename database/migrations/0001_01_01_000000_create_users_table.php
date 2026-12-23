<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            // Unique branded user code (e.g. USR-8F3A9K1) — generated via HasPublicId trait
            $table->string('user_code', 20)->nullable()->unique();

            // Access control
            $table->enum('role', ['admin', 'trader'])->default('trader')->index();
            $table->enum('status', ['active', 'blocked', 'suspended'])->default('active')->index();

            // Creator (who created this account; deleted creator becomes null)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // Identity
            $table->string('first_name', 60);
            $table->string('last_name', 60)->nullable();
            $table->string('username', 40)->nullable()->unique();
            $table->string('email', 120)->unique();

            // Contact
            $table->string('country_code', 6)->default('+91');
            $table->string('mobile', 15)->nullable();
            $table->unique(['country_code', 'mobile']);

            // Customization (JSON)
            $table->json('permissions')->nullable();
            $table->json('settings')->nullable();

            // Auth
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();

            // Preferences
            $table->string('preferred_currency', 10)->default('USD');
            $table->string('timezone')->default('auto');

            // Access / moderation
            $table->string('login_redirect')->nullable();
            $table->string('status_reason')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['role', 'status']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
