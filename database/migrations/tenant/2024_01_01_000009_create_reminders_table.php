<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->onDelete('cascade');
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');

            // Reminder configuration
            $table->enum('type', [
                'booking_confirmation',
                'appointment_reminder_24h',
                'appointment_reminder_2h',
                'check_in_reminder',
                'follow_up_survey',
                'rebooking_suggestion',
                'birthday_greeting',
                'service_maintenance'
            ])->index();

            // Scheduling
            $table->timestamp('scheduled_for')->index(); // When to send
            $table->timestamp('sent_at')->nullable()->index();
            $table->enum('status', ['pending', 'sent', 'failed', 'cancelled'])->default('pending')->index();

            // Delivery method
            $table->enum('delivery_method', ['email', 'sms', 'push', 'both'])->default('email');
            $table->boolean('email_enabled')->default(true);
            $table->boolean('sms_enabled')->default(false);
            $table->boolean('push_enabled')->default(false);

            // Content and personalization
            $table->string('subject', 255)->nullable(); // Email subject or SMS preview
            $table->text('message'); // The actual message content
            $table->json('variables')->nullable(); // Template variables for personalization
            $table->string('template_name', 100)->nullable(); // Template identifier

            // Delivery tracking
            $table->string('email_message_id', 100)->nullable(); // Provider message ID
            $table->string('sms_message_id', 100)->nullable();
            $table->boolean('email_delivered')->default(false);
            $table->boolean('sms_delivered')->default(false);
            $table->timestamp('email_delivered_at')->nullable();
            $table->timestamp('sms_delivered_at')->nullable();

            // Engagement tracking
            $table->boolean('email_opened')->default(false);
            $table->boolean('email_clicked')->default(false);
            $table->timestamp('email_opened_at')->nullable();
            $table->timestamp('email_clicked_at')->nullable();
            $table->unsignedInteger('click_count')->default(0);

            // Error handling and retry logic
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->unsignedTinyInteger('max_retries')->default(3);
            $table->timestamp('next_retry_at')->nullable()->index();
            $table->text('failure_reason')->nullable();
            $table->json('delivery_errors')->nullable(); // Log of delivery attempts

            // Business rules
            $table->boolean('is_promotional')->default(false); // GDPR compliance
            $table->boolean('respect_quiet_hours')->default(true);
            $table->time('earliest_send_time')->default('08:00'); // Don't send before
            $table->time('latest_send_time')->default('20:00'); // Don't send after

            // A/B testing and analytics
            $table->string('campaign_id', 50)->nullable()->index();
            $table->string('variant', 20)->default('default'); // A/B test variant
            $table->json('analytics_data')->nullable();

            $table->timestamps();

            // Performance indexes for reminder processing
            $table->index(['scheduled_for', 'status']);
            $table->index(['next_retry_at', 'status']);
            $table->index(['booking_id', 'type', 'status']);
            $table->index(['customer_id', 'type', 'sent_at']);

            // Delivery tracking indexes
            $table->index(['delivery_method', 'status', 'scheduled_for']);
            $table->index(['sent_at', 'email_delivered', 'sms_delivered']);
            $table->index(['email_opened', 'email_clicked']);

            // Analytics and reporting indexes
            $table->index(['type', 'sent_at', 'status']);
            $table->index(['campaign_id', 'variant', 'sent_at']);
            $table->index(['is_promotional', 'sent_at']);

            // Cleanup and maintenance indexes
            $table->index(['created_at', 'status']);
            $table->index(['retry_count', 'max_retries', 'status']);

            // Composite indexes for complex queries
            $table->index(['customer_id', 'delivery_method', 'sent_at']);
            $table->index(['booking_id', 'scheduled_for', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};