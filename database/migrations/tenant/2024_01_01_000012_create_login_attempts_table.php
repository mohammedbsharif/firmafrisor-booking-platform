<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191)->index();
            $table->string('ip_address', 45)->index();
            $table->string('user_agent', 500)->nullable();
            $table->enum('status', ['success', 'failed', 'blocked', 'two_factor_required'])->index();
            $table->string('failure_reason', 100)->nullable();
            $table->string('two_factor_method', 50)->nullable(); // totp, backup_code
            $table->json('metadata')->nullable(); // Additional context data
            $table->timestamp('attempted_at')->index();

            // Composite indexes for rate limiting
            $table->index(['email', 'attempted_at']);
            $table->index(['ip_address', 'attempted_at']);
            $table->index(['status', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_attempts');
    }
};