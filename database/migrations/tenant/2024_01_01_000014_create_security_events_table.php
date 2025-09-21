<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->string('event_type', 100)->index(); // login, logout, 2fa_setup, password_change, etc.
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->index();
            $table->string('ip_address', 45)->index();
            $table->string('user_agent', 500)->nullable();
            $table->json('event_data')->nullable(); // Additional event context
            $table->json('location_data')->nullable(); // Geolocation if available
            $table->boolean('is_suspicious')->default(false)->index();
            $table->string('risk_score', 10)->nullable(); // For future ML-based risk assessment
            $table->timestamp('occurred_at')->index();

            // Indexes for security monitoring
            $table->index(['user_id', 'event_type', 'occurred_at']);
            $table->index(['event_type', 'severity', 'occurred_at']);
            $table->index(['ip_address', 'is_suspicious', 'occurred_at']);
            $table->index(['is_suspicious', 'severity', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};