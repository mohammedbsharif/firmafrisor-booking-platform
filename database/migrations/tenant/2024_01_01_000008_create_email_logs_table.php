<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->onDelete('cascade');
            $table->string('email_type')->index(); // confirmation, reminder, rescheduled, cancelled, follow_up
            $table->string('recipient_email')->index();
            $table->string('subject')->nullable();
            $table->timestamp('sent_at')->index();
            $table->timestamp('delivered_at')->nullable()->index();
            $table->timestamp('opened_at')->nullable()->index();
            $table->timestamp('clicked_at')->nullable()->index();
            $table->timestamp('bounced_at')->nullable()->index();
            $table->text('bounce_reason')->nullable();
            $table->timestamp('unsubscribed_at')->nullable()->index();
            $table->string('status')->default('sent')->index(); // sent, delivered, opened, clicked, bounced, failed, unsubscribed
            $table->string('provider_message_id')->nullable()->index();
            $table->string('tenant_id')->index();
            $table->json('metadata')->nullable(); // Additional tracking data
            $table->timestamps();

            // Indexes for performance
            $table->index(['email_type', 'sent_at']);
            $table->index(['status', 'sent_at']);
            $table->index(['tenant_id', 'sent_at']);
            $table->index(['booking_id', 'email_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};