<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->onDelete('cascade');
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');

            // Token details
            $table->string('token', 64)->unique()->index(); // UUID or secure random token
            $table->enum('type', [
                'booking_confirmation',
                'booking_cancellation',
                'booking_reschedule',
                'feedback_request',
                'booking_reminder',
                'check_in',
                'payment_link'
            ])->index();

            // Token lifecycle
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('max_uses')->default(1);
            $table->unsignedInteger('use_count')->default(0);

            // Security and tracking
            $table->string('ip_address', 45)->nullable(); // IP when token was created
            $table->string('user_agent', 500)->nullable();
            $table->json('usage_log')->nullable(); // Track when and how token was used

            // Action-specific data
            $table->json('payload')->nullable(); // Additional data for the action
            $table->string('redirect_url', 500)->nullable(); // Where to redirect after action

            // Email/SMS tracking
            $table->string('delivery_method', 20)->nullable(); // email, sms, both
            $table->timestamp('sent_at')->nullable();
            $table->boolean('delivered')->default(false);
            $table->string('delivery_reference', 100)->nullable(); // Email/SMS provider reference

            $table->timestamps();

            // Performance indexes
            $table->index(['token', 'is_active', 'expires_at']);
            $table->index(['booking_id', 'type', 'is_active']);
            $table->index(['customer_id', 'type', 'created_at']);
            $table->index(['type', 'expires_at', 'is_active']);
            $table->index(['expires_at', 'is_active']);
            $table->index(['used_at', 'type']);

            // Cleanup indexes
            $table->index(['expires_at', 'used_at']); // For cleaning expired tokens
            $table->index(['created_at', 'is_active']); // For analytics
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_tokens');
    }
};